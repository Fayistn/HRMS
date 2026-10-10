# Private Document Uploads

Employee documents and leave supporting documents are stored on Laravel's private `local` disk. They are never placed in the public web directory and can only be downloaded through an authorized application route.

## Supported files

- PDF
- Word (`.doc`, `.docx`)
- Excel and data files (`.xls`, `.xlsx`, `.csv`)
- Plain text (`.txt`)
- Images (`.jpg`, `.jpeg`, `.png`, `.webp`)

The application limit is 25 MB per file. Change `DOCUMENT_UPLOAD_MAX_KB` to configure it. Keep PHP's `upload_max_filesize` and `post_max_size` greater than or equal to the application limit; `post_max_size` should include extra room for the rest of the form.

## Storage and security

- Files are written below `storage/app/private/tenants/{tenant}/...`.
- Generated server filenames are collision-resistant; the original filename is retained only as document metadata.
- Laravel validates both the file content/MIME type and the permitted extension.
- A database failure removes the newly stored file so an orphan is not left behind.
- Employee-vault access is limited to the document owner or an authorized employee administrator. Leave evidence is limited to its owner and authorized reviewers.

## Deployment checklist

1. Ensure PHP file uploads are enabled.
2. Make `storage`, including `storage/app/tmp`, and `bootstrap/cache` writable by the application service account.
3. Configure PHP's `upload_tmp_dir` to use a writable directory when the operating-system temporary directory is unavailable.
4. Set PHP `upload_max_filesize` and `post_max_size` above the chosen application limit.
5. Set `DOCUMENT_UPLOAD_MAX_KB` in `.env` if the default 25 MB limit is unsuitable.
6. Run `php artisan optimize:clear` after changing upload or filesystem configuration.

If an upload fails, check `storage/logs/laravel.log`, the PHP temporary upload directory, free disk space, and web-server/PHP request-size limits.

## Windows local server

Start the application with the maintained script:

```powershell
powershell -ExecutionPolicy Bypass -File .\scripts\start-local.ps1
```

The script detects Laravel Herd PHP (or uses `HRMS_PHP_BINARY`/`php` from `PATH`), creates `storage/app/tmp`, and applies the PHP upload settings before request parsing begins. Laravel cannot repair an unwritable PHP upload temporary directory after the request has arrived.
