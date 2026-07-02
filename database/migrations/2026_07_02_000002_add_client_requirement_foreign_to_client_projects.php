<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private string $constraint = 'client_projects_client_requirement_id_foreign';

    public function up(): void
    {
        if (! Schema::hasTable('client_projects')
            || ! Schema::hasTable('client_requirements')
            || ! Schema::hasColumn('client_projects', 'client_requirement_id')
            || $this->driver() === 'sqlite'
            || $this->hasForeignKey()
        ) {
            return;
        }

        $this->clearOrphanRequirementReferences();

        Schema::table('client_projects', function (Blueprint $table): void {
            $table->foreign('client_requirement_id', $this->constraint)
                ->references('id')
                ->on('client_requirements')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('client_projects')
            || ! Schema::hasColumn('client_projects', 'client_requirement_id')
            || $this->driver() === 'sqlite'
            || ! $this->hasForeignKey()
        ) {
            return;
        }

        Schema::table('client_projects', function (Blueprint $table): void {
            $table->dropForeign($this->constraint);
        });
    }

    private function driver(): string
    {
        return DB::connection()->getDriverName();
    }

    private function hasForeignKey(): bool
    {
        if (! in_array($this->driver(), ['mysql', 'mariadb'], true)) {
            return false;
        }

        $result = DB::selectOne(
            'select constraint_name from information_schema.key_column_usage where table_schema = database() and table_name = ? and column_name = ? and referenced_table_name is not null limit 1',
            ['client_projects', 'client_requirement_id'],
        );

        return $result !== null;
    }

    private function clearOrphanRequirementReferences(): void
    {
        if (! in_array($this->driver(), ['mysql', 'mariadb'], true)) {
            return;
        }

        DB::statement(
            'update client_projects left join client_requirements on client_projects.client_requirement_id = client_requirements.id set client_projects.client_requirement_id = null where client_projects.client_requirement_id is not null and client_requirements.id is null',
        );
    }
};
