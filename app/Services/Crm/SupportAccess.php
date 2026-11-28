<?php

namespace App\Services\Crm;

use App\Services\BusinessDataContext;
use App\Services\BusinessWorkspace;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use stdClass;

class SupportAccess
{
    public function __construct(private readonly CrmAccess $crm, private readonly BusinessWorkspace $workspace) {}

    public function settings(int $tenant): ?stdClass
    {
        return Schema::hasTable('crm_support_settings') ? $this->crm->business($tenant, 'crm_support_settings')->first() : null;
    }

    public function active(BusinessDataContext $context): bool
    {
        return $this->crm->enabled($context) && $this->settings($context->tenant()->id)?->enabled;
    }

    public function visible(?BusinessDataContext $context): bool
    {
        return $this->crm->allows($context) && Schema::hasTable('crm_support_tickets')
            && ($this->active($context) || $this->tickets($context)->exists());
    }

    public function context(Request $request, string $mode = 'existing'): BusinessDataContext
    {
        $context = $this->workspace->dataContext($request);
        abort_unless(Schema::hasTable('crm_support_tickets') && $this->crm->allows($context, $mode === 'configure' ? 'configure' : 'read'), 403);
        abort_unless(match ($mode) {
            'configure' => $this->crm->enabled($context),
            'create' => $context->branch && $this->active($context),
            default => $this->active($context) || $this->tickets($context)->exists(),
        }, 403);

        return $context;
    }

    public function write(Request $request, string $mode, Closure $write): mixed
    {
        $context = $this->context($request, $mode);

        return $this->workspace->writeData($request, $context, function (BusinessDataContext $fresh) use ($request, $context, $mode, $write) {
            abort_unless($fresh->branch?->id === $context->branch?->id, 403);
            $this->context($request, $mode);

            return $write($fresh);
        });
    }

    public function tickets(BusinessDataContext $context): Builder
    {
        return $this->crm->records($context, 'crm_support_tickets');
    }
}
