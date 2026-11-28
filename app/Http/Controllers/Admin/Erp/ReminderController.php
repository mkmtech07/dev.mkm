<?php

namespace App\Http\Controllers\Admin\Erp;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Services\Erp\EnterpriseReminders;
use App\Services\Erp\OperationsAccess;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class ReminderController extends Controller
{
    public function __construct(private readonly OperationsAccess $access, private readonly EnterpriseReminders $reminders) {}

    public function index(Request $request, Tenant $tenant): Response
    {
        $context = $this->access->context($request, 'projects');
        $rows = $this->reminders->inbox($context)->orderByDesc('erp_reminders.id')->simplePaginate(25)
            ->through(fn ($reminder) => [
                'id' => $reminder->id, 'label' => $this->reminders->label($reminder->kind),
                'read' => (bool) $reminder->is_read, 'created_at' => $reminder->created_at,
            ]);

        return ($request->expectsJson() ? response()->json($rows)
            : response()->view('admin.business.erp.reminders', compact('tenant', 'context', 'rows')))
            ->header('Cache-Control', 'private, no-store');
    }

    public function mark(Request $request, Tenant $tenant, int $record): Response
    {
        $this->access->write($request, 'projects', fn ($context) => $this->reminders->mark($context, $record));

        return $request->expectsJson() ? response()->noContent() : to_route('admin.business.erp.reminders', $tenant);
    }
}
