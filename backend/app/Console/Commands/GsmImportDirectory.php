<?php
namespace App\Console\Commands;
use App\Services\Gsm\GsmDirectoryImport;
use Illuminate\Console\Command;
final class GsmImportDirectory extends Command {
    protected $signature='gsm:import-directory {csv : Local trusted LGD-mapped CSV path} {--commit : Save after validation}';
    protected $description='Validate or import Haryana districts/blocks/village groups and LGD-coded villages';
    public function handle(GsmDirectoryImport $import):int {try{$result=$import->import($this->argument('csv'),!$this->option('commit'));$this->line(json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE));return $result['rejected']===0?self::SUCCESS:self::FAILURE;}catch(\Throwable $e){$this->error($e->getMessage());return self::FAILURE;}}
}
