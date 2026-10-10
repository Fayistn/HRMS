<?php

declare(strict_types=1);

namespace App\Services\Tenant;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

class PrivateDocumentStorage
{
    public function store(UploadedFile $file, string $directory, string $namePrefix): string
    {
        if (! $file->isValid()) {
            throw new InvalidArgumentException($this->uploadErrorMessage($file->getError()));
        }

        $extension = strtolower($file->getClientOriginalExtension() ?: ($file->guessExtension() ?: ''));
        $allowed = config('document_uploads.extensions', []);

        if ($extension === '' || ! in_array($extension, $allowed, true)) {
            throw new InvalidArgumentException('Unsupported file type. Upload PDF, image, Word, Excel, CSV, or text files only.');
        }

        $maxBytes = ((int) config('document_uploads.max_kilobytes', 25600)) * 1024;
        if (($file->getSize() ?: 0) > $maxBytes) {
            throw new InvalidArgumentException('The document exceeds the configured 25 MB upload limit.');
        }

        $safePrefix = Str::slug($namePrefix) ?: 'document';
        $fileName = $safePrefix.'-'.now()->format('YmdHisv').'-'.Str::random(12).'.'.$extension;
        $disk = Storage::disk('local');

        if (! $disk->directoryExists($directory) && ! $disk->makeDirectory($directory)) {
            throw new RuntimeException('The private document directory could not be created.');
        }

        $storedPath = $disk->putFileAs($directory, $file, $fileName);
        if (! is_string($storedPath) || ! $disk->exists($storedPath)) {
            throw new RuntimeException('The document could not be written to private storage.');
        }

        return $storedPath;
    }

    public function deleteIfExists(?string $path): void
    {
        if ($path && Storage::disk('local')->exists($path)) {
            Storage::disk('local')->delete($path);
        }
    }

    private function uploadErrorMessage(int $error): string
    {
        return match ($error) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'The document is larger than the server upload limit.',
            UPLOAD_ERR_PARTIAL => 'The document upload was interrupted. Please try again.',
            UPLOAD_ERR_NO_FILE => 'No document was received by the server.',
            UPLOAD_ERR_NO_TMP_DIR => 'The server upload temporary directory is unavailable.',
            UPLOAD_ERR_CANT_WRITE => 'The server could not write the uploaded document.',
            UPLOAD_ERR_EXTENSION => 'A server extension stopped the document upload.',
            default => 'The document upload failed before it reached storage.',
        };
    }
}
