<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $usesSqlite = $this->usesSqlite();

        Schema::table('student_dashboard_snapshots', function (Blueprint $table) {
            if (! Schema::hasColumn('student_dashboard_snapshots', 'exam_scope_key')) {
                $table->string('exam_scope_key', 40)->default('default')->after('exam_id');
            }

            if (! Schema::hasColumn('student_dashboard_snapshots', 'supplement')) {
                $table->json('supplement')->nullable()->after('today_target');
            }
        });

        DB::table('student_dashboard_snapshots')
            ->select(['id', 'exam_id'])
            ->orderBy('id')
            ->chunkById(200, function ($rows): void {
                foreach ($rows as $row) {
                    DB::table('student_dashboard_snapshots')
                        ->where('id', $row->id)
                        ->update([
                            'exam_scope_key' => $row->exam_id ? sprintf('exam:%d', $row->exam_id) : 'default',
                        ]);
                }
            });

        $duplicateGroups = DB::table('student_dashboard_snapshots')
            ->select(['id', 'user_id', 'exam_scope_key', 'computed_at', 'updated_at'])
            ->orderBy('id')
            ->get()
            ->groupBy(fn ($row) => sprintf('%d|%s', $row->user_id, $row->exam_scope_key));

        foreach ($duplicateGroups as $rows) {
            if ($rows->count() < 2) {
                continue;
            }

            $sorted = $rows->sort(function ($left, $right) {
                $leftComputed = strtotime((string) ($left->computed_at ?? '')) ?: 0;
                $rightComputed = strtotime((string) ($right->computed_at ?? '')) ?: 0;

                if ($leftComputed !== $rightComputed) {
                    return $rightComputed <=> $leftComputed;
                }

                $leftUpdated = strtotime((string) ($left->updated_at ?? '')) ?: 0;
                $rightUpdated = strtotime((string) ($right->updated_at ?? '')) ?: 0;

                if ($leftUpdated !== $rightUpdated) {
                    return $rightUpdated <=> $leftUpdated;
                }

                return $right->id <=> $left->id;
            })->values();

            $keepId = $sorted->first()?->id;
            $deleteIds = $sorted
                ->skip(1)
                ->pluck('id')
                ->filter()
                ->values();

            if ($keepId && $deleteIds->isNotEmpty()) {
                DB::table('student_dashboard_snapshots')
                    ->whereIn('id', $deleteIds->all())
                    ->delete();
            }
        }

        if (! $this->indexExists('student_dashboard_snapshots', 'student_dashboard_snapshots_user_id_index')) {
            Schema::table('student_dashboard_snapshots', function (Blueprint $table) {
                $table->index('user_id', 'student_dashboard_snapshots_user_id_index');
            });
        }

        if (! $this->indexExists('student_dashboard_snapshots', 'student_dashboard_snapshots_exam_id_index')) {
            Schema::table('student_dashboard_snapshots', function (Blueprint $table) {
                $table->index('exam_id', 'student_dashboard_snapshots_exam_id_index');
            });
        }

        if (! $usesSqlite && $this->foreignKeyExists('student_dashboard_snapshots', 'student_dashboard_snapshots_user_id_foreign')) {
            Schema::table('student_dashboard_snapshots', function (Blueprint $table) {
                $table->dropForeign('student_dashboard_snapshots_user_id_foreign');
            });
        }

        if (! $usesSqlite && $this->foreignKeyExists('student_dashboard_snapshots', 'student_dashboard_snapshots_exam_id_foreign')) {
            Schema::table('student_dashboard_snapshots', function (Blueprint $table) {
                $table->dropForeign('student_dashboard_snapshots_exam_id_foreign');
            });
        }

        if ($this->indexExists('student_dashboard_snapshots', 'student_dashboard_snapshots_user_exam_unique')) {
            Schema::table('student_dashboard_snapshots', function (Blueprint $table) {
                $table->dropUnique('student_dashboard_snapshots_user_exam_unique');
            });
        }

        if (! $this->indexExists('student_dashboard_snapshots', 'student_dashboard_snapshots_user_scope_unique')) {
            Schema::table('student_dashboard_snapshots', function (Blueprint $table) {
                $table->unique(['user_id', 'exam_scope_key'], 'student_dashboard_snapshots_user_scope_unique');
            });
        }

        if (! $usesSqlite && ! $this->foreignKeyExists('student_dashboard_snapshots', 'student_dashboard_snapshots_user_id_foreign')) {
            Schema::table('student_dashboard_snapshots', function (Blueprint $table) {
                $table->foreign('user_id', 'student_dashboard_snapshots_user_id_foreign')
                    ->references('id')
                    ->on('users')
                    ->cascadeOnDelete();
            });
        }

        if (! $usesSqlite && ! $this->foreignKeyExists('student_dashboard_snapshots', 'student_dashboard_snapshots_exam_id_foreign')) {
            Schema::table('student_dashboard_snapshots', function (Blueprint $table) {
                $table->foreign('exam_id', 'student_dashboard_snapshots_exam_id_foreign')
                    ->references('id')
                    ->on('taxonomy_exams')
                    ->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if ($this->indexExists('student_dashboard_snapshots', 'student_dashboard_snapshots_user_scope_unique')) {
            Schema::table('student_dashboard_snapshots', function (Blueprint $table) {
                $table->dropUnique('student_dashboard_snapshots_user_scope_unique');
            });
        }

        if (! $this->indexExists('student_dashboard_snapshots', 'student_dashboard_snapshots_user_exam_unique')) {
            Schema::table('student_dashboard_snapshots', function (Blueprint $table) {
                $table->unique(['user_id', 'exam_id'], 'student_dashboard_snapshots_user_exam_unique');
            });
        }

        Schema::table('student_dashboard_snapshots', function (Blueprint $table) {
            if (Schema::hasColumn('student_dashboard_snapshots', 'supplement')) {
                $table->dropColumn('supplement');
            }

            if (Schema::hasColumn('student_dashboard_snapshots', 'exam_scope_key')) {
                $table->dropColumn('exam_scope_key');
            }
        });
    }    

    protected function indexExists(string $table, string $indexName): bool
    {
        $driver = DB::connection()->getDriverName();

        return match ($driver) {
            'sqlite' => collect(DB::select(sprintf(
                "PRAGMA index_list('%s')",
                $this->quoteIdentifier($table)
            )))->contains(fn ($index) => ($index->name ?? null) === $indexName),
            'pgsql' => DB::table('pg_indexes')
                ->where('schemaname', DB::raw('current_schema()'))
                ->where('tablename', $table)
                ->where('indexname', $indexName)
                ->exists(),
            default => DB::table('information_schema.statistics')
                ->where('table_schema', DB::getDatabaseName())
                ->where('table_name', $table)
                ->where('index_name', $indexName)
                ->exists(),
        };
    }

    protected function foreignKeyExists(string $table, string $constraintName): bool
    {
        $driver = DB::connection()->getDriverName();

        if ($driver === 'sqlite') {
            return false;
        }

        return DB::table('information_schema.table_constraints')
            ->where(
                'table_schema',
                $driver === 'pgsql' ? DB::raw('current_schema()') : DB::getDatabaseName()
            )
            ->where('table_name', $table)
            ->where('constraint_name', $constraintName)
            ->where('constraint_type', 'FOREIGN KEY')
            ->exists();
    }

    protected function usesSqlite(): bool
    {
        return DB::connection()->getDriverName() === 'sqlite';
    }

    protected function quoteIdentifier(string $identifier): string
    {
        if (! preg_match('/^[A-Za-z0-9_]+$/', $identifier)) {
            throw new InvalidArgumentException(sprintf('Unsafe identifier [%s] passed to migration metadata lookup.', $identifier));
        }

        return $identifier;
    }
};
