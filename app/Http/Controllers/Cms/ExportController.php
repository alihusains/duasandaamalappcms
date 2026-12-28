<?php

namespace App\Http\Controllers\Cms;

use App\Http\Controllers\Controller;
use App\Services\CmsService;
use Illuminate\Support\Facades\File;

class ExportController extends Controller
{
    public function index()
    {
        return view('cms.export.index');
    }

    public function download()
    {
        $source = $this->resolveSource();
        $filename = 'dna_gu_final_'.$this->timestamp().'.sqlite';
        $target = storage_path('app/'.$filename);

        $this->vacuumSnapshot($target);
        CmsService::log('exported', 'database', null, 'Downloaded full CMS database snapshot '.$filename);

        return $this->downloadFile($target, $filename);
    }

    public function downloadClientFacing()
    {
        $source = $this->resolveSource();
        $filename = 'dna_gu_final_client_'.$this->timestamp().'.sqlite';
        $target = storage_path('app/'.$filename);

        $this->createClientFacingCopy($source, $target);
        CmsService::log('exported', 'database', null, 'Downloaded client-facing database snapshot '.$filename);

        return $this->downloadFile($target, $filename);
    }

    private function resolveSource(): string
    {
        $source = (string) config('database.connections.dna.database');
        if (! is_file($source) && ! str_starts_with($source, '/') && ! preg_match('/^[A-Za-z]:[\\\/]/', $source)) {
            $source = base_path($source);
        }
        abort_if(! is_file($source), 404, 'CMS database file not found.');

        return $source;
    }

    private function timestamp(): string
    {
        return now()->format('Ymd_His');
    }

    private function vacuumSnapshot(string $target): void
    {
        $escaped = str_replace("'", "''", $target);
        try {
            CmsService::db()->statement("VACUUM INTO '{$escaped}'");
        } catch (\Throwable $e) {
            File::copy($this->resolveSource(), $target);
        }
    }

    private function createClientFacingCopy(string $source, string $target): void
    {
        @unlink($target);

        $reader = new \PDO('sqlite:'.$source);
        $reader->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $writer = new \PDO('sqlite:'.$target);
        $writer->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);

        $writer->beginTransaction();

        try {
            $tables = $reader->query("SELECT name, sql FROM sqlite_master WHERE type = 'table' AND sql IS NOT NULL AND name NOT LIKE 'sqlite_%' ORDER BY rowid")->fetchAll(\PDO::FETCH_ASSOC);

            foreach ($tables as $table) {
                $name = (string) $table['name'];
                if ($this->isExcludedClientTable($name)) {
                    continue;
                }

                if (strtolower($name) === 'items') {
                    $this->copyClientItemsTable($reader, $writer, (string) $table['sql']);

                    continue;
                }

                $writer->exec((string) $table['sql']);
                $this->copyTableRows($reader, $writer, $name);
            }

            $indexes = $reader->query("SELECT name, tbl_name, sql FROM sqlite_master WHERE type = 'index' AND sql IS NOT NULL ORDER BY rowid")->fetchAll(\PDO::FETCH_ASSOC);
            foreach ($indexes as $index) {
                $name = (string) $index['name'];
                $tbl = (string) $index['tbl_name'];
                if ($this->isExcludedClientTable($tbl) || $this->isExcludedClientTable($name) || $this->referencesExcludedClientObject((string) $index['sql'])) {
                    continue;
                }

                $writer->exec((string) $index['sql']);
            }

            $views = $reader->query("SELECT name, sql FROM sqlite_master WHERE type = 'view' AND sql IS NOT NULL ORDER BY rowid")->fetchAll(\PDO::FETCH_ASSOC);
            foreach ($views as $view) {
                $name = (string) $view['name'];
                if ($this->isExcludedClientTable($name) || $this->referencesExcludedClientObject((string) $view['sql'])) {
                    continue;
                }

                $writer->exec((string) $view['sql']);
            }

            $triggers = $reader->query("SELECT name, tbl_name, sql FROM sqlite_master WHERE type = 'trigger' AND sql IS NOT NULL ORDER BY rowid")->fetchAll(\PDO::FETCH_ASSOC);
            foreach ($triggers as $trigger) {
                $name = (string) $trigger['name'];
                $tbl = (string) $trigger['tbl_name'];
                if ($this->isExcludedClientTable($tbl) || $this->isExcludedClientTable($name) || $this->referencesExcludedClientObject((string) $trigger['sql'])) {
                    continue;
                }

                $writer->exec((string) $trigger['sql']);
            }

            $writer->commit();
        } catch (\Throwable $e) {
            if ($writer->inTransaction()) {
                $writer->rollBack();
            }
            throw $e;
        } finally {
            $reader = null;
            $writer = null;
        }
    }

    private function isExcludedClientTable(string $name): bool
    {
        $lower = strtolower($name);

        return str_starts_with($lower, 'majmuo_') || $lower === 'events_aamal_list';
    }

    private function referencesExcludedClientObject(string $sql): bool
    {
        $lower = strtolower($sql);

        return str_contains($lower, 'majmuo_')
            || str_contains($lower, 'events_aamal_list')
            || str_contains($lower, 'is_line_by_line');
    }

    private function copyClientItemsTable(\PDO $reader, \PDO $writer, string $createSql): void
    {
        $columns = $reader->query("PRAGMA table_info('items')")->fetchAll(\PDO::FETCH_ASSOC);
        $kept = array_values(array_filter(
            $columns,
            fn (array $column): bool => ! in_array($column['name'], ['is_line_by_line', 'majmuo_cont_id'], true)
        ));

        $definitions = [];
        foreach ($kept as $column) {
            $definition = '"'.str_replace('"', '""', $column['name']).'" '.($column['type'] ?: 'TEXT');
            if ((int) $column['notnull'] === 1) {
                $definition .= ' NOT NULL';
            }
            if ($column['dflt_value'] !== null) {
                $definition .= ' DEFAULT '.$column['dflt_value'];
            }
            if ((int) $column['pk'] === 1) {
                $definition .= ' PRIMARY KEY';
            }
            $definitions[] = $definition;
        }

        // Preserve custom table constraints/options from the source CREATE TABLE.
        $tableOptions = '';
        if (preg_match('/\)\s*(.*)$/s', trim($createSql), $matches) === 1) {
            $tableOptions = trim($matches[1]);
        }

        $writer->exec('CREATE TABLE "items" ('.implode(', ', $definitions).')'.($tableOptions !== '' ? ' '.$tableOptions : ''));

        $columnNames = array_column($kept, 'name');
        if ($columnNames === []) {
            return;
        }

        $quoted = array_map(fn (string $column): string => '"'.str_replace('"', '""', $column).'"', $columnNames);
        $rows = $reader->query('SELECT '.implode(', ', $quoted).' FROM "items"');
        $insert = $writer->prepare('INSERT INTO "items" ('.implode(', ', $quoted).') VALUES ('.implode(', ', array_fill(0, count($columnNames), '?')).')');
        foreach ($rows as $row) {
            $insert->execute(array_map(fn (string $column): mixed => $row[$column], $columnNames));
        }
    }

    private function copyTableRows(\PDO $reader, \PDO $writer, string $name): void
    {
        $quotedName = '"'.str_replace('"', '""', $name).'"';
        $rows = $reader->query('SELECT * FROM '.$quotedName);
        $first = $rows->fetch(\PDO::FETCH_ASSOC);
        if ($first === false) {
            return;
        }

        $columnNames = array_keys($first);
        $quoted = array_map(fn (string $column): string => '"'.str_replace('"', '""', $column).'"', $columnNames);
        $insert = $writer->prepare('INSERT INTO '.$quotedName.' ('.implode(', ', $quoted).') VALUES ('.implode(', ', array_fill(0, count($columnNames), '?')).')');
        do {
            $insert->execute(array_map(fn (string $column): mixed => $first[$column], $columnNames));
            $first = $rows->fetch(\PDO::FETCH_ASSOC);
        } while ($first !== false);
    }

    private function downloadFile(string $target, string $filename)
    {
        abort_if(! is_file($target), 404, 'Database export could not be created.');

        return response()->download($target, $filename, [
            'Content-Type' => 'application/vnd.sqlite3',
        ])->deleteFileAfterSend(true);
    }
}
