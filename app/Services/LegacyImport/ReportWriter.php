<?php

namespace App\Services\LegacyImport;

use Illuminate\Support\Facades\Storage;

class ReportWriter
{
    protected string $basePath = 'import-reports';

    /**
     * Write CSV report
     */
    public function csv(string $filename, array $headers, array $rows): void
    {
        $path = "{$this->basePath}/{$filename}";
        
        // Ensure directory exists
        Storage::makeDirectory($this->basePath);

        // Create CSV content
        $content = $this->arrayToCsv(array_merge([$headers], $rows));

        // Write to storage
        Storage::put($path, $content);
    }

    /**
     * Write JSON report
     */
    public function json(string $filename, array $data): void
    {
        $path = "{$this->basePath}/{$filename}";
        Storage::makeDirectory($this->basePath);
        Storage::put($path, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }

    /**
     * Append rows to existing CSV
     */
    public function appendCsv(string $filename, array $rows): void
    {
        $path = "{$this->basePath}/{$filename}";
        
        if (!Storage::exists($path)) {
            // If file doesn't exist, we can't append without headers
            return;
        }

        $content = $this->arrayToCsv($rows);
        Storage::append($path, $content);
    }

    /**
     * Convert array to CSV string
     */
    protected function arrayToCsv(array $rows): string
    {
        if (empty($rows)) {
            return '';
        }

        $output = fopen('php://temp', 'r+');
        
        foreach ($rows as $row) {
            fputcsv($output, $row);
        }

        rewind($output);
        $csv = stream_get_contents($output);
        fclose($output);

        return $csv;
    }

    /**
     * Get report path
     */
    public function getPath(string $filename): string
    {
        return storage_path("app/{$this->basePath}/{$filename}");
    }

    /**
     * Check if report exists
     */
    public function exists(string $filename): bool
    {
        return Storage::exists("{$this->basePath}/{$filename}");
    }

    /**
     * Delete a report
     */
    public function delete(string $filename): bool
    {
        return Storage::delete("{$this->basePath}/{$filename}");
    }

    /**
     * Clear all reports
     */
    public function clearAll(): void
    {
        $files = Storage::files($this->basePath);
        Storage::delete($files);
    }
}

