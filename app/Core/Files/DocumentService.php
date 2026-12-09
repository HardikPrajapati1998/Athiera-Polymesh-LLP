<?php

namespace App\Core\Files;

use App\Core\Audit\AuditLogger;
use App\Models\Document;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class DocumentService
{
    public function __construct(private AuditLogger $auditLogger) {}

    public function store(UploadedFile $file, User $actor): Document
    {
        $disk = 'local';
        $path = $file->store('erp-documents/'.$actor->getKey(), $disk);

        if (! is_string($path)) {
            throw new RuntimeException('The document could not be stored.');
        }

        try {
            return DB::transaction(function () use ($file, $actor, $disk, $path): Document {
                $document = Document::query()->create([
                    'uploaded_by' => $actor->getKey(),
                    'disk' => $disk,
                    'path' => $path,
                    'original_name' => Str::limit($file->getClientOriginalName(), 255, ''),
                    'mime_type' => (string) $file->getMimeType(),
                    'size_bytes' => (int) $file->getSize(),
                    'sha256' => hash_file('sha256', $file->getRealPath()),
                ]);

                $this->auditLogger->record($actor, 'core.document.uploaded', $document, [], [
                    'original_name' => $document->original_name,
                    'mime_type' => $document->mime_type,
                    'size_bytes' => $document->size_bytes,
                    'sha256' => $document->sha256,
                ]);

                return $document;
            });
        } catch (\Throwable $exception) {
            Storage::disk($disk)->delete($path);

            throw $exception;
        }
    }

    public function delete(Document $document, User $actor): void
    {
        DB::transaction(function () use ($document, $actor): void {
            $document->delete();

            $this->auditLogger->record($actor, 'core.document.deleted', $document, [
                'original_name' => $document->original_name,
                'sha256' => $document->sha256,
            ]);
        });

        if (! Storage::disk($document->disk)->delete($document->path)) {
            Log::warning('Private ERP document could not be removed from storage.', [
                'document_id' => $document->getKey(),
            ]);
        }
    }
}
