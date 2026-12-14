<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AuditLogController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'event' => ['nullable', 'string', 'max:100'],
            'actor_id' => ['nullable', 'integer'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $logs = AuditLog::query()
            ->when($filters['event'] ?? null, fn (Builder $query, string $event) => $query->where('event', 'like', str_replace(['%', '_'], ['\%', '\_'], $event).'%'))
            ->when($filters['actor_id'] ?? null, fn (Builder $query, int $actorId) => $query->where('actor_id', $actorId))
            ->when($filters['from'] ?? null, fn (Builder $query, string $from) => $query->where('created_at', '>=', CarbonImmutable::parse($from)->startOfDay()))
            ->when($filters['to'] ?? null, fn (Builder $query, string $to) => $query->where('created_at', '<=', CarbonImmutable::parse($to)->endOfDay()))
            ->orderByDesc('id')
            ->paginate(50)
            ->withQueryString();

        $actors = User::query()->whereIn('id', $logs->pluck('actor_id')->filter()->unique())->pluck('name', 'id');

        return view('admin.audit.index', [
            'logs' => $logs,
            'actors' => $actors,
            'users' => User::query()->orderBy('name')->get(['id', 'name']),
            'eventGroups' => AuditLog::query()->selectRaw('DISTINCT event')->orderBy('event')->pluck('event')
                ->map(fn (string $event) => explode('.', $event)[0])->unique()->values(),
        ]);
    }
}
