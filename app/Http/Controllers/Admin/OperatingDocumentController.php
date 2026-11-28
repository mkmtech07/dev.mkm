<?php

namespace App\Http\Controllers\Admin;

use App\Enums\BusinessRole;
use App\Http\Controllers\Controller;
use App\Models\Billing\SalesPayment;
use App\Models\Tenant;
use App\Services\Accounting\AccountingAccess;
use App\Services\Accounting\AccountingPeriods;
use App\Services\Accounting\OperatingDocuments;
use App\Services\Accounting\SupportingDocuments;
use App\Services\Billing\BillingAmounts;
use App\Services\Billing\Gst;
use App\Services\BusinessDataContext;
use App\Support\CsvCell;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use stdClass;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OperatingDocumentController extends Controller
{
    public function __construct(private readonly AccountingAccess $access, private readonly AccountingPeriods $periods,
        private readonly OperatingDocuments $documents) {}

    public function index(Request $request, Tenant $tenant, string $kind): View
    {
        $context = $this->context($request, $kind);
        $filters = $this->filters($request);
        $query = $this->records($context, $kind, $filters);
        $summary = (clone $query)->where('accounting_documents.status', 'posted')
            ->selectRaw('SUM(total_minor) as total, SUM(paid_minor) as paid')->first();
        $entries = $query->select('accounting_documents.*', 'categories.name as category_name', 'journals.number')
            ->latest('document_date')->latest('accounting_documents.id')->paginate(30)->withQueryString();
        $ready = $this->periods->settings($tenant->id)?->initialized_at;
        $canManage = $this->access->allows($context, 'settings');
        $accounts = $canManage ? DB::table('accounting_accounts')->where('tenant_id', $tenant->id)->where('classification', $kind)
            ->when($kind === 'income', fn (Builder $rows) => $rows->where('subtype', 'other'))
            ->whereNull('branch_id')->where('active', true)->where('postable', true)->where('controlled', false)->get(['id', 'name']) : collect();

        return view('admin.business.accounting.documents', compact('tenant', 'context', 'kind', 'entries', 'ready', 'filters', 'summary', 'canManage', 'accounts'));
    }

    public function form(Request $request, Tenant $tenant, string $kind, ?int $record = null): View
    {
        $context = $this->context($request, $kind);
        $context->requireBranch();
        $this->periods->initialized($tenant->id);
        $document = $record ? $this->record($context, $kind, $record, true) : null;
        abort_if($document && $document->status !== 'draft', 403);
        abort_if($document && $context->membership->role === BusinessRole::Manager && $document->created_by !== $context->membership->user_id, 403);
        $categories = DB::table('accounting_categories')->where('tenant_id', $tenant->id)->where('kind', $kind)->where('active', true)->orderBy('name')->get();
        $supplier = $document?->supplier_id ? DB::table('purchase_suppliers')->where('tenant_id', $tenant->id)->find($document->supplier_id, ['name', 'code']) : null;
        $key = $document->request_key ?? (string) Str::uuid();

        return view('admin.business.accounting.document-form', compact('tenant', 'context', 'kind', 'document', 'categories', 'supplier', 'key'));
    }

    public function save(Request $request, Tenant $tenant, string $kind, ?int $record = null): RedirectResponse
    {
        $id = $this->access->write($request, 'documents', function (BusinessDataContext $context) use ($request, $kind, $record): int {
            $this->guardKind($context, $kind);
            $data = $request->validate([
                'request_key' => 'required|uuid', 'category_id' => 'required|integer|min:1', 'supplier_id' => 'nullable|integer|min:1',
                'document_date' => 'required|date_format:Y-m-d|before_or_equal:'.today(Gst::TIMEZONE)->toDateString(),
                'due_on' => 'nullable|date_format:Y-m-d|after_or_equal:document_date', 'reference' => 'nullable|string|max:160',
                'payee' => 'nullable|string|max:160', 'description' => 'required|string|max:500', 'notes' => 'nullable|string|max:1000',
                'amount' => 'required', 'cgst' => 'nullable', 'sgst' => 'nullable', 'utgst' => 'nullable', 'igst' => 'nullable',
                'method' => ['nullable', Rule::in(array_keys(SalesPayment::METHODS))], 'attachment' => SupportingDocuments::RULE,
            ]);
            $existing = $record ? $this->record($context, $kind, $record, true) : null;
            $id = $this->documents->save($context, $kind, $data, $existing);
            if ($upload = $data['attachment'] ?? null) {
                $doc = $this->record($context, $kind, $id, true);
                abort_unless($doc->status === 'draft', 409);
                $path = SupportingDocuments::store($upload, "accounting-support/{$doc->tenant_id}/{$doc->id}");
                DB::table('accounting_documents')->where('id', $id)->update(['attachment_path' => $path, 'updated_at' => now()]);
            }

            return $id;
        });

        return to_route('admin.business.expenses.show', [$tenant, $kind, $id])->with('success', 'Draft saved.');
    }

    public function show(Request $request, Tenant $tenant, string $kind, int $record): View
    {
        $context = $this->context($request, $kind);
        $document = $this->record($context, $kind, $record);
        $category = DB::table('accounting_categories')->where('tenant_id', $tenant->id)->find($document->category_id);
        $journal = $document->journal_id ? DB::table('accounting_journals')->where('tenant_id', $tenant->id)->find($document->journal_id) : null;
        $payments = DB::table('accounting_expense_payments')->where('accounting_expense_payments.tenant_id', $tenant->id)->where('document_id', $record)
            ->leftJoin('accounting_journals', 'accounting_journals.id', '=', 'accounting_expense_payments.journal_id')
            ->leftJoin('accounting_journals as reversals', 'reversals.reverses_id', '=', 'accounting_expense_payments.journal_id')
            ->select('accounting_expense_payments.*', 'accounting_journals.number', 'reversals.id as reversal_id', 'reversals.number as reversal_number')->orderBy('paid_on')->get();
        $canManage = $this->access->allows($context, 'settings');
        $canPost = $this->access->allows($context, 'post');
        $canWrite = $context->branch && $document->branch_id === $context->branch->id;

        return view('admin.business.accounting.document', compact('tenant', 'context', 'kind', 'document', 'category', 'journal', 'payments', 'canManage', 'canPost', 'canWrite'));
    }

    public function action(Request $request, Tenant $tenant, string $kind, int $record, string $action): RedirectResponse
    {
        $this->access->write($request, 'documents', function (BusinessDataContext $context) use ($request, $kind, $record, $action): void {
            $this->guardKind($context, $kind);
            $context->requireBranch();
            $doc = $this->record($context, $kind, $record, true);
            match ($action) {
                'approve' => $this->documents->approve($context, $doc),
                'pay' => $this->pay($context, $doc, $request),
                'reverse' => $this->reverse($context, $doc, $request),
                'cancel' => $this->cancel($context, $doc),
            };
        });

        return to_route('admin.business.expenses.show', [$tenant, $kind, $record])->with('success', 'Document updated.');
    }

    public function download(Request $request, Tenant $tenant, string $kind, int $record): StreamedResponse
    {
        $context = $this->context($request, $kind);
        $doc = $this->record($context, $kind, $record);
        return SupportingDocuments::download($doc->attachment_path, "accounting-support/{$tenant->id}/{$doc->id}", $kind.'-'.$record);
    }

    public function reversePayment(Request $request, Tenant $tenant, string $kind, int $record, int $payment): RedirectResponse
    {
        abort_unless($kind === 'expense', 404);
        $this->access->write($request, 'documents', function (BusinessDataContext $context) use ($request, $kind, $record, $payment): void {
            abort_unless($this->access->allows($context, 'settings'), 403);
            $doc = $this->record($context, $kind, $record, true);
            $data = $request->validate(['date' => 'required|date_format:Y-m-d', 'reason' => 'required|string|max:500', 'confirmed' => 'required|accepted']);
            $this->documents->reversePayment($context, $doc, $payment, $data['date'], $data['reason']);
        });

        return to_route('admin.business.expenses.show', [$tenant, $kind, $record])->with('success', 'Reversing payment journal recorded.');
    }

    public function category(Request $request, Tenant $tenant, string $kind): RedirectResponse
    {
        $this->access->write($request, 'documents', function (BusinessDataContext $context) use ($request, $kind): void {
            abort_unless($this->access->allows($context, 'settings'), 403);
            $this->documents->category($context, ['kind' => $kind, ...$request->validate(['name' => 'required|string|max:120', 'account_id' => 'required|integer|min:1'])]);
        });

        return back()->with('success', 'Category added.');
    }

    public function export(Request $request, Tenant $tenant, string $kind): StreamedResponse
    {
        $context = $this->context($request, $kind);
        $rows = $this->records($context, $kind, $this->filters($request))
            ->select('accounting_documents.*', 'categories.name as category_name', 'journals.number')->orderBy('document_date')->orderBy('accounting_documents.id');

        return response()->streamDownload(function () use ($rows): void {
            $output = fopen('php://output', 'wb');
            fwrite($output, "\xEF\xBB\xBF");
            $line = fn (array $cells) => fputcsv($output, array_map(CsvCell::protect(...), $cells), ',', '"', '');
            $line(['Document', 'Date', 'Category', 'Description', 'Reference', 'Status', 'Total (INR)', 'Paid (INR)']);
            foreach ($rows->cursor() as $row) {
                $line([$row->number ?? 'Draft #'.$row->id, $row->document_date, $row->category_name, $row->description, $row->reference, $row->status,
                    BillingAmounts::format($row->total_minor), BillingAmounts::format($row->paid_minor)]);
            }
            fclose($output);
        }, $kind.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    private function context(Request $request, string $kind): BusinessDataContext
    {
        $context = $this->access->context($request, 'documents');
        $this->guardKind($context, $kind);

        return $context;
    }

    private function guardKind(BusinessDataContext $context, string $kind): void
    {
        abort_if($kind === 'income' && $context->membership->role === BusinessRole::Manager, 403);
    }

    private function record(BusinessDataContext $context, string $kind, int $record, bool $write = false): stdClass
    {
        return ($write ? $this->access->exactScope($context, 'accounting_documents')->lockForUpdate() : $this->access->records($context, 'accounting_documents'))
            ->where('kind', $kind)->find($record) ?? abort(404);
    }

    private function records(BusinessDataContext $context, string $kind, array $filters): Builder
    {
        return $this->access->records($context, 'accounting_documents')->where('accounting_documents.kind', $kind)
            ->join('accounting_categories as categories', 'categories.id', '=', 'accounting_documents.category_id')
            ->leftJoin('accounting_journals as journals', 'journals.id', '=', 'accounting_documents.journal_id')
            ->when(isset($filters['from']), fn (Builder $rows) => $rows->where('document_date', '>=', $filters['from']))
            ->when(isset($filters['to']), fn (Builder $rows) => $rows->where('document_date', '<=', $filters['to']))
            ->when(isset($filters['category_id']), fn (Builder $rows) => $rows->where('category_id', $filters['category_id']))
            ->when(isset($filters['status']), fn (Builder $rows) => $rows->where('accounting_documents.status', $filters['status']));
    }

    private function filters(Request $request): array
    {
        return $request->validate(['from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d|after_or_equal:from',
            'category_id' => 'nullable|integer|min:1', 'status' => 'nullable|in:draft,posted,reversed,cancelled']);
    }

    private function pay(BusinessDataContext $context, stdClass $doc, Request $request): void
    {
        abort_unless($this->access->allows($context, 'post'), 403);
        $this->documents->payment($context, $doc, $request->validate([
            'amount' => 'required', 'method' => ['required', Rule::in(array_keys(SalesPayment::METHODS))],
            'paid_on' => 'required|date_format:Y-m-d', 'reference' => 'nullable|string|max:160', 'request_key' => 'required|uuid',
        ]));
    }

    private function reverse(BusinessDataContext $context, stdClass $doc, Request $request): void
    {
        abort_unless($this->access->allows($context, 'settings'), 403);
        $data = $request->validate(['date' => 'required|date_format:Y-m-d', 'reason' => 'required|string|max:500', 'confirmed' => 'required|accepted']);
        $this->documents->reverse($context, $doc, $data['date'], $data['reason']);
    }

    private function cancel(BusinessDataContext $context, stdClass $doc): void
    {
        abort_unless($doc->created_by === $context->membership->user_id || $this->access->allows($context, 'post'), 403);
        if ($doc->status !== 'draft') {
            throw ValidationException::withMessages(['document' => 'Only an unposted draft can be cancelled.']);
        }
        $this->access->exactScope($context, 'accounting_documents')->where('id', $doc->id)->update(['status' => 'cancelled', 'updated_at' => now()]);
    }
}
