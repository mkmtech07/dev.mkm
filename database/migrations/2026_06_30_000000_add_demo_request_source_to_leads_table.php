<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** @var array<int, string> */
    private array $sourcesWithDemo = [
        'contact_form',
        'quote_request',
        'service_enquiry',
        'demo_request',
        'phone_call',
        'whatsapp',
        'manual',
        'other',
    ];

    /** @var array<int, string> */
    private array $sourcesWithoutDemo = [
        'contact_form',
        'quote_request',
        'service_enquiry',
        'phone_call',
        'whatsapp',
        'manual',
        'other',
    ];

    public function up(): void
    {
        $this->modifySourceEnum($this->sourcesWithDemo);
    }

    public function down(): void
    {
        if (Schema::hasTable('leads') && Schema::hasColumn('leads', 'source')) {
            DB::table('leads')->where('source', 'demo_request')->update(['source' => 'other']);
        }

        $this->modifySourceEnum($this->sourcesWithoutDemo);
    }

    /**
     * @param array<int, string> $sources
     */
    private function modifySourceEnum(array $sources): void
    {
        if (! Schema::hasTable('leads') || ! Schema::hasColumn('leads', 'source')) {
            return;
        }

        if (DB::connection()->getDriverName() !== 'mysql') {
            return;
        }

        $values = collect($sources)
            ->map(fn (string $source) => "'".str_replace("'", "''", $source)."'")
            ->implode(',');

        DB::statement("ALTER TABLE leads MODIFY source ENUM({$values}) NOT NULL DEFAULT 'manual'");
    }
};
