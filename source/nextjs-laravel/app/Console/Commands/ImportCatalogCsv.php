<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\CatalogImportService;
use Illuminate\Console\Command;

class ImportCatalogCsv extends Command
{
    protected $signature = 'catalog:import {file : Đường dẫn CSV} {--commit : Nhập catalog sau khi phân tích} {--demos : Tạo mẫu demo đủ điều kiện sau commit} {--admin=admin@reloop.vn}';
    protected $description = 'Xem trước hoặc nhập CSV nguồn; tạo demo chỉ trong local/testing.';

    public function handle(CatalogImportService $service): int
    {
        $file = $this->argument('file');
        if (!is_file($file) || filesize($file)>8*1024*1024) { $this->error('CSV không tồn tại hoặc quá 8 MB.'); return self::FAILURE; }
        if ($this->option('demos') && !$this->option('commit')) { $this->error('--demos yêu cầu --commit.'); return self::FAILURE; }
        $actor = User::where('email',$this->option('admin'))->where('status','ACTIVE')->whereHas('roles',fn($q)=>$q->where('role_code','ADMIN'))->firstOrFail();
        $batch = $service->preview(file_get_contents($file),basename($file),$actor->user_id);
        if ($this->option('commit')) $batch = $service->commit($batch->id,$batch->sha256);
        $demo = $this->option('demos') ? $service->demos($batch->id,null,$actor->user_id) : null;
        $this->line(json_encode(['id'=>$batch->id,'status'=>$batch->status,'summary'=>$batch->summary,'demos'=>$demo ? ['created'=>$demo['created'],'skipped'=>$demo['skipped']] : null],JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT));
        return self::SUCCESS;
    }
}
