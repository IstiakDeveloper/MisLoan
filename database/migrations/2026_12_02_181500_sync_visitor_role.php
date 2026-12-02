<?php

use App\Support\RoleCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('roles')) {
            RoleCatalog::sync();
        }
    }

    public function down(): void
    {
        // Intentionally left empty; do not delete roles on rollback.
    }
};
