<?php

namespace App\Console\Commands;

use App\Http\Controllers\SiteDiscoveryController;
use Illuminate\Console\Command;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;

class WriteSeoDiscoveryFiles extends Command
{
    protected $signature = 'seo:write-files {--base-url= : Override base URL (defaults to APP_URL)} {--public : Also write static snapshots into public/}';

    protected $description = 'Generate sitemap.xml and AI search discovery files (llms.txt, llms-full.txt, ai-catalog.json)';

    public function handle(SiteDiscoveryController $controller): int
    {
        $baseUrl = rtrim((string) ($this->option('base-url') ?: config('app.url') ?: 'https://riyanshliving.in'), '/');
        $request = Request::create($baseUrl . '/', 'GET');

        $files = [
            'sitemap.xml' => $controller->sitemap($request)->getContent(),
            'llms.txt' => $controller->llmsTxt($request)->getContent(),
            'llms-full.txt' => $controller->llmsFullTxt($request)->getContent(),
            'ai-catalog.json' => $controller->aiCatalog($request)->getContent(),
        ];

        $storageDir = storage_path('app/seo');
        File::ensureDirectoryExists($storageDir);

        foreach ($files as $name => $content) {
            File::put($storageDir . DIRECTORY_SEPARATOR . $name, (string) $content);
            $this->info("Wrote {$storageDir}/{$name} (" . strlen((string) $content) . ' bytes)');

            if ($this->option('public')) {
                File::put(public_path($name), (string) $content);
                $this->info("Wrote public/{$name}");
            }
        }

        return self::SUCCESS;
    }
}
