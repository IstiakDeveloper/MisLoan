<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class MergeDuplicateUserCommand extends Command
{
    protected $signature = 'users:merge-duplicate
        {from=188 : Duplicate user ID to transfer data from and permanently delete}
        {to=113 : Target user ID to keep}
        {--dry-run : Preview affected records without modifying the database}
        {--force : Run without interactive confirmation}';

    protected $description = 'Transfer all admissions, loans, and user references from a duplicate user to the primary user and permanently delete the duplicate';

    /** @var list<string> */
    private const CLEANUP_ONLY_TABLES = [
        'user_branches',
        'user_areas',
        'user_zones',
        'sessions',
    ];

    public function handle(): int
    {
        $fromId = (int) $this->argument('from');
        $toId = (int) $this->argument('to');

        if ($fromId <= 0 || $toId <= 0 || $fromId === $toId) {
            $this->error('Invalid user IDs. "from" and "to" must be different positive integers.');

            return self::FAILURE;
        }

        $toUser = User::query()->find($toId);
        if (! $toUser) {
            $this->error("Target user ID {$toId} not found (or is soft-deleted).");

            return self::FAILURE;
        }

        $fromUser = User::withTrashed()->find($fromId);
        if (! $fromUser) {
            $this->error("Duplicate user ID {$fromId} not found.");

            return self::FAILURE;
        }

        $this->info("Keep   : #{$toUser->id} {$toUser->name} (username: {$toUser->username}, pin: {$toUser->pin})");
        $this->warn("Delete : #{$fromUser->id} {$fromUser->name} (username: {$fromUser->username}, pin: {$fromUser->pin})");

        $references = $this->findReferences($fromId);

        if ($references === []) {
            $this->line('No referencing rows found for user #'.$fromId.'.');
        } else {
            $this->table(
                ['Table', 'Column', 'Rows to Transfer'],
                array_map(fn (array $r) => [$r['table'], $r['column'], $r['count']], $references)
            );
        }

        if ($this->option('dry-run')) {
            $this->info('Dry run complete. No changes were made.');

            return self::SUCCESS;
        }

        if (! $this->option('force') && ! $this->confirm("Transfer all records from #{$fromId} to #{$toId} and permanently delete #{$fromId}?")) {
            $this->comment('Aborted.');

            return self::FAILURE;
        }

        DB::transaction(function () use ($fromId, $toId, $fromUser, $references): void {
            foreach ($references as $ref) {
                $affected = DB::table($ref['table'])
                    ->where($ref['column'], $fromId)
                    ->update([$ref['column'] => $toId]);

                $this->line("Updated {$ref['table']}.{$ref['column']}: {$affected} row(s)");
            }

            foreach (self::CLEANUP_ONLY_TABLES as $table) {
                if (Schema::hasTable($table)) {
                    DB::table($table)->where('user_id', $fromId)->delete();
                }
            }

            $fromUser->forceDelete();
        });

        $this->info("Done! User #{$fromId} has been merged into #{$toId} and permanently deleted.");

        return self::SUCCESS;
    }

    /**
     * @return list<array{table: string, column: string, count: int}>
     */
    private function findReferences(int $userId): array
    {
        $dbName = DB::getDatabaseName();

        $columns = DB::select(
            "SELECT DISTINCT TABLE_NAME, COLUMN_NAME
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = ?
               AND TABLE_NAME != 'users'
               AND (
                   COLUMN_NAME IN ('user_id','created_by','updated_by','deleted_by','submitted_by','reviewed_by','approved_by','rejected_by','assigned_officer_id','field_officer_id','officer_id','actor_id','approver_id','sender_id','recipient_id','causer_id')
                   OR COLUMN_NAME LIKE '%\\_user\\_id'
                   OR COLUMN_NAME LIKE '%\\_by'
               )",
            [$dbName]
        );

        $hits = [];
        foreach ($columns as $col) {
            $table = $col->TABLE_NAME;
            $column = $col->COLUMN_NAME;

            if (in_array($table, self::CLEANUP_ONLY_TABLES, true)) {
                continue;
            }

            $count = DB::table($table)->where($column, $userId)->count();
            if ($count > 0) {
                $hits[] = [
                    'table' => $table,
                    'column' => $column,
                    'count' => $count,
                ];
            }
        }

        return $hits;
    }
}
