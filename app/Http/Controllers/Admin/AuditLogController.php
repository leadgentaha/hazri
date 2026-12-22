<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\Toast;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AuditLogController extends Controller
{
    public function print(Request $request): View
    {
        $filters = $this->validateFilters($request);
        $query = $this->filteredQuery($filters)->orderByDesc('id');
        $totalMatching = (clone $query)->count();
        $logs = $query->limit(300)->get();
        $actors = User::query()->whereIn('id', $logs->pluck('actor_id')->filter()->unique())->pluck('name', 'id');

        return view('admin.audit.print', [
            'logs' => $logs,
            'actors' => $actors,
            'truncated' => $totalMatching > 300,
            'totalMatching' => $totalMatching,
            'appliedFilters' => array_filter([
                'Event' => $filters['event'] ?? null,
                'Search' => $filters['search'] ?? null,
                'From' => $filters['from'] ?? null,
                'To' => $filters['to'] ?? null,
            ]),
            'backUrl' => route('admin.audit.index', $filters),
        ]);
    }

    public function index(Request $request): View
    {
        $filters = $this->validateFilters($request);
        $perPage = (int) ($filters['per_page'] ?? 25);
        $query = $this->filteredQuery($filters);

        $logs = (clone $query)
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();

        $actors = User::query()->whereIn('id', $logs->pluck('actor_id')->filter()->unique())->pluck('name', 'id');

        $counts = [
            'total' => AuditLog::query()->count(),
            'last_24h' => AuditLog::query()->where('created_at', '>=', now()->subDay())->count(),
            'actors' => AuditLog::query()->whereNotNull('actor_id')->distinct('actor_id')->count('actor_id'),
            'matched' => $logs->total(),
        ];

        return view('admin.audit.index', [
            'logs' => $logs,
            'actors' => $actors,
            'counts' => $counts,
            'filters' => $filters,
            'perPage' => $perPage,
            'users' => User::query()->orderBy('name')->get(['id', 'name']),
            'eventGroups' => AuditLog::query()->selectRaw('DISTINCT event')->orderBy('event')->pluck('event')
                ->map(fn (string $event) => explode('.', $event)[0])->unique()->values(),
        ]);
    }

    public function clear(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'older_than_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
        ]);
        $days = (int) ($data['older_than_days'] ?? 0);

        $deleted = $days > 0
            ? AuditLog::query()->where('created_at', '<', now()->subDays($days))->delete()
            : AuditLog::query()->delete();

        AuditLog::query()->create([
            'actor_id' => $request->user()->id,
            'event' => 'audit.cleared',
            'subject_type' => AuditLog::class,
            'subject_id' => 0,
            'properties' => ['deleted_count' => $deleted, 'older_than_days' => $days],
            'ip_address' => $request->ip(),
            'created_at' => now(),
        ]);

        $label = $days > 0 ? "Removed {$deleted} audit entry/entries older than {$days} days." : "Cleared {$deleted} audit entry/entries.";

        return redirect()->route('admin.audit.index')
            ->with('status', $label)
            ->with('toast', Toast::success('Audit log cleaned', $label));
    }

    public function export(Request $request): StreamedResponse
    {
        $filters = $this->validateFilters($request);
        $query = $this->filteredQuery($filters)->orderByDesc('id');
        $actors = User::query()->pluck('name', 'id');

        return response()->streamDownload(function () use ($query, $actors): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Timestamp', 'Actor', 'IP address', 'Event', 'Subject type', 'Subject ID', 'Properties']);
            $query->chunk(500, function ($logs) use ($out, $actors): void {
                foreach ($logs as $log) {
                    $actor = $log->actor_id ? ($actors[$log->actor_id] ?? 'Deleted user #'.$log->actor_id) : 'System';
                    fputcsv($out, array_map([$this, 'csvSafe'], [
                        $log->created_at?->format('Y-m-d H:i:s'),
                        $actor,
                        $log->ip_address,
                        $log->event,
                        class_basename((string) $log->subject_type),
                        $log->subject_id,
                        $log->properties ? json_encode($log->properties, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : '',
                    ]));
                }
            });
            fclose($out);
        }, 'audit-log-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateFilters(Request $request): array
    {
        return $request->validate([
            'event' => ['nullable', 'string', 'max:100'],
            'actor_id' => ['nullable', 'integer'],
            'search' => ['nullable', 'string', 'max:100'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'per_page' => ['nullable', Rule::in(['15', '25', '50', '100'])],
        ]);
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function filteredQuery(array $filters): Builder
    {
        $search = trim((string) ($filters['search'] ?? ''));

        return AuditLog::query()
            ->when($filters['event'] ?? null, fn (Builder $query, string $event) => $query->where('event', 'like', str_replace(['%', '_'], ['\\%', '\\_'], $event).'%'))
            ->when($filters['actor_id'] ?? null, fn (Builder $query, int $actorId) => $query->where('actor_id', $actorId))
            ->when($filters['from'] ?? null, fn (Builder $query, string $from) => $query->where('created_at', '>=', CarbonImmutable::parse($from)->startOfDay()))
            ->when($filters['to'] ?? null, fn (Builder $query, string $to) => $query->where('created_at', '<=', CarbonImmutable::parse($to)->endOfDay()))
            ->when($search !== '', function (Builder $query) use ($search): void {
                $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search).'%';
                $query->where(fn (Builder $inner) => $inner
                    ->where('event', 'like', $like)
                    ->orWhere('ip_address', 'like', $like)
                    ->orWhere('subject_type', 'like', $like)
                    ->orWhere('subject_id', 'like', $like));
            });
    }

    private function csvSafe(mixed $value): string
    {
        $str = (string) $value;

        return preg_match('/^[=+\-@\t\r]/', $str) ? "'".$str : $str;
    }
}
