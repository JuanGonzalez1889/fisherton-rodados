<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class LogLivewireUpload
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->path() !== 'livewire/upload-file') {
            return $next($request);
        }

        $files = collect($request->allFiles())
            ->flatten()
            ->filter(fn ($file) => $file instanceof UploadedFile)
            ->map(fn (UploadedFile $file) => [
                'size_bytes' => $file->getSize(),
                'mime_type' => $file->getMimeType(),
            ])
            ->values()
            ->all();

        $context = [
            'file_count' => count($files),
            'files' => $files,
            'content_length' => $request->header('Content-Length'),
        ];
        $startedAt = microtime(true);

        Log::info('Livewire upload request received', $context);

        try {
            $response = $next($request);
        } catch (Throwable $exception) {
            Log::error('Livewire upload request failed', $context + [
                'duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
            ]);

            throw $exception;
        }

        $context += [
            'status' => $response->getStatusCode(),
            'duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
        ];

        if ($response->getStatusCode() >= 400) {
            Log::warning('Livewire upload request completed with an error status', $context);
        } else {
            Log::info('Livewire upload request completed', $context);
        }

        return $response;
    }
}
