@extends('layouts.app')

@section('title', 'HR letters')
@section('heading', 'HR letters')

@section('content')
    <div class="space-y-8">
        <p class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
            Issued letters keep an encrypted snapshot and template version. Salary letters require salary view and print permissions.
        </p>

        @can('letters.create')
            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                <h2 class="text-lg font-semibold">Create a template version</h2>
                <p class="mt-1 text-sm text-slate-600">
                    Saving the same template name creates a new version. Supported placeholders:
                    @verbatim
                        <code>{{employee_name}}</code>, <code>{{employee_code}}</code>, <code>{{designation}}</code>, <code>{{department}}</code>, <code>{{branch}}</code>, <code>{{joining_date}}</code>, <code>{{issue_date}}</code>, <code>{{salary}}</code>, <code>{{currency_code}}</code>, <code>{{signatory_name}}</code>, <code>{{signatory_title}}</code>.
                    @endverbatim
                </p>
                <form method="POST" action="{{ route('letters.templates.store') }}" class="mt-4 grid gap-3 md:grid-cols-2">@csrf
                    <label class="text-sm font-medium">Template name<input name="name" maxlength="255" required class="mt-1 block w-full rounded-lg border-slate-300 text-sm"></label>
                    <label class="text-sm font-medium">Letter type<select name="letter_type" required class="mt-1 block w-full rounded-lg border-slate-300 text-sm"><option value="experience">Experience</option><option value="salary">Salary</option><option value="employment">Employment / certificate</option><option value="appointment">Appointment</option><option value="other">Other</option></select></label>
                    <label class="text-sm font-medium">Authorized signatory<input name="signatory_name" maxlength="255" class="mt-1 block w-full rounded-lg border-slate-300 text-sm"></label>
                    <label class="text-sm font-medium">Signatory title<input name="signatory_title" maxlength="255" class="mt-1 block w-full rounded-lg border-slate-300 text-sm"></label>
                    <label class="text-sm font-medium md:col-span-2">Template body<textarea name="body" maxlength="30000" rows="8" required class="mt-1 block w-full rounded-lg border-slate-300 text-sm"></textarea></label>
                    <div class="md:col-span-2"><button class="rounded-lg bg-hazri-800 px-4 py-2 text-sm font-medium text-white">Save new version</button></div>
                </form>
            </section>
        @endcan

        @can('letters.issue')
            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                <h2 class="text-lg font-semibold">Issue a letter</h2>
                <form method="POST" action="{{ route('letters.issue') }}" class="mt-4 grid gap-3 md:grid-cols-4">@csrf
                    <label class="text-sm font-medium">Employee<select name="employee_id" required class="mt-1 block w-full rounded-lg border-slate-300 text-sm"><option value="">Select</option>@foreach ($employees as $employee)<option value="{{ $employee->id }}">{{ $employee->employee_code }} · {{ $employee->full_name }}</option>@endforeach</select></label>
                    <label class="text-sm font-medium">Template<select name="template_id" required class="mt-1 block w-full rounded-lg border-slate-300 text-sm"><option value="">Select</option>@foreach ($templates->where('is_active', true) as $template)<option value="{{ $template->id }}">{{ $template->name }} · v{{ $template->version }} ({{ ucfirst($template->letter_type) }})</option>@endforeach</select></label>
                    <label class="text-sm font-medium">Document number<input name="document_number" maxlength="100" required class="mt-1 block w-full rounded-lg border-slate-300 text-sm"></label>
                    <label class="text-sm font-medium">Issue date<input type="date" name="issued_on" value="{{ today()->format('Y-m-d') }}" required class="mt-1 block w-full rounded-lg border-slate-300 text-sm"></label>
                    <div class="md:col-span-4"><button class="rounded-lg bg-hazri-800 px-4 py-2 text-sm font-medium text-white">Issue and retain snapshot</button></div>
                </form>
            </section>
        @endcan

        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
            <h2 class="text-lg font-semibold">Issued letters</h2>
            <div class="mt-4 overflow-x-auto">
                <table class="w-full min-w-[700px] text-left text-sm">
                    <thead class="border-b border-slate-200 text-xs uppercase text-slate-500"><tr><th class="py-2 pr-3">Employee</th><th class="py-2 pr-3">Title / number</th><th class="py-2 pr-3">Template version</th><th class="py-2 pr-3">Issued</th><th class="py-2 pr-3">Status</th><th class="py-2">Actions</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($letters as $letter)
                            <tr>
                                <td class="py-3 pr-3">{{ $letter->employee->employee_code }} · {{ $letter->employee->full_name }}</td>
                                <td class="py-3 pr-3">{{ $letter->title }}<span class="block text-xs text-slate-500">{{ $letter->document_number }}</span></td>
                                <td class="py-3 pr-3">{{ $letter->template_name }}{{ $letter->template_version ? ' · v'.$letter->template_version : '' }}</td>
                                <td class="py-3 pr-3">{{ $letter->issued_on->format('M j, Y') }}</td>
                                <td class="py-3 pr-3"><x-stamp :status="$letter->status" /></td>
                                <td class="py-3">
                                    @if ($letter->status === 'issued')
                                        @can('letters.download')
                                            <a class="text-hazri-800 underline" href="{{ route('letters.print', $letter) }}">Print view</a>
                                            <a class="ml-2 text-hazri-800 underline" href="{{ route('letters.pdf', $letter) }}">Download PDF</a>
                                        @endcan
                                        @can('letters.revoke')
                                            <form method="POST" action="{{ route('letters.revoke', $letter) }}" class="mt-1 flex gap-1">@csrf<input name="reason" maxlength="2000" required placeholder="Revocation reason" class="w-40 rounded border-slate-300 text-xs"><button class="text-xs text-rose-800 underline">Revoke</button></form>
                                        @endcan
                                    @endif
                                    @if ($letter->status === 'revoked')
                                        <span class="text-xs text-slate-500">Revoked {{ $letter->revoked_at?->format('M j, Y') }}</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="py-5 text-center text-slate-500">No letters have been issued.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            {{ $letters->links() }}
        </section>
    </div>
@endsection
