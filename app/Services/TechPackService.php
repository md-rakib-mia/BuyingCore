<?php

namespace App\Services;

use App\Models\Enquiry;
use App\Models\Style;
use App\Models\StyleFile;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;
use ZipArchive;

/**
 * Tech pack and other files of a style.
 *
 * Policy (also in docs/ASSUMPTIONS.md):
 *  - Allowed: PDF, PNG, JPG/JPEG, XLSX, DOCX. Up to 10 MB each and 15 files per style. The real content is
 *    checked, not just the extension: PDF, PNG and JPEG by their signature (finfo), Office files must be a ZIP
 *    that holds [Content_Types].xml. HTML, SVG, scripts and archives are never accepted.
 *  - Files are stored on the PRIVATE disk under a random name; the original name is only a label. They are
 *    downloaded through the controller (always as an attachment), never through a public URL.
 *  - Files are staff-only: no customer page lists or serves them.
 *  - Uploading and deleting follow the BOM rule: allowed until the enquiry is converted to an order or closed.
 *    Downloading is always allowed for staff with the merchandising permission.
 *
 * Callers must authorize first; this class contains no permission checks.
 */
class TechPackService
{
    public const MAX_BYTES = 10 * 1024 * 1024;
    public const MAX_FILES = 15;

    /** extension => accepted finfo types. Office files are verified separately as ZIP packages. */
    private const TYPES = [
        'pdf' => ['application/pdf'],
        'png' => ['image/png'],
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'xlsx' => ['application/zip', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/octet-stream'],
        'docx' => ['application/zip', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/octet-stream'],
    ];

    public function __construct(private readonly AuditLogger $audit)
    {
    }

    /** @throws ValidationException */
    public function upload(Style $style, mixed $file, mixed $kind, User $actor): StyleFile
    {
        $kind = (string) $kind;

        if (! array_key_exists($kind, StyleFile::KINDS)) {
            throw ValidationException::withMessages(['kind' => 'Choose what kind of file this is.']);
        }

        if (! $file instanceof UploadedFile || ! $file->isValid()) {
            throw ValidationException::withMessages(['file' => 'Choose a file to upload. If you did choose one, it may be larger than the server allows.']);
        }

        $size = (int) $file->getSize();

        if ($size < 1) {
            throw ValidationException::withMessages(['file' => 'The file is empty.']);
        }

        if ($size > self::MAX_BYTES) {
            throw ValidationException::withMessages(['file' => 'The file is larger than 10 MB.']);
        }

        $ext = strtolower((string) pathinfo((string) $file->getClientOriginalName(), PATHINFO_EXTENSION));

        if (! isset(self::TYPES[$ext])) {
            throw ValidationException::withMessages(['file' => 'Only PDF, PNG, JPG, XLSX and DOCX files are accepted.']);
        }

        $path = (string) $file->getRealPath();
        $mime = $this->detect($path);

        if (! in_array($mime, self::TYPES[$ext], true) || (in_array($ext, ['xlsx', 'docx'], true) && ! $this->isOfficePackage($path, $ext))) {
            throw ValidationException::withMessages(['file' => 'The content of this file does not match its type ('.$ext.'). It was not uploaded.']);
        }

        $stored = 'style-files/'.$style->id.'/'.bin2hex(random_bytes(20)).'.'.($ext === 'jpeg' ? 'jpg' : $ext);
        $label = $this->label((string) $file->getClientOriginalName());
        $hash = (string) hash_file('sha256', $path);

        Storage::disk('local')->putFileAs(dirname($stored), $file, basename($stored));

        try {
            return DB::transaction(function () use ($style, $kind, $label, $stored, $mime, $size, $hash, $ext, $actor) {
                $enquiry = Enquiry::query()->whereKey($style->enquiry_id)->lockForUpdate()->firstOrFail();

                if (in_array($enquiry->status, [Enquiry::STATUS_CONVERTED, Enquiry::STATUS_CLOSED], true)) {
                    throw ValidationException::withMessages(['file' => 'Files can no longer change because the enquiry is '.strtolower($enquiry->statusLabel()).'.']);
                }

                if ($style->files()->count() >= self::MAX_FILES) {
                    throw ValidationException::withMessages(['file' => 'A style can hold at most '.self::MAX_FILES.' files. Delete one first.']);
                }

                $row = new StyleFile;
                $row->forceFill([
                    'style_id' => $style->id, 'kind' => $kind, 'original_name' => $label, 'stored_path' => $stored,
                    'mime' => in_array($ext, ['xlsx', 'docx'], true) ? 'application/vnd.openxmlformats-officedocument' : $mime,
                    'size_bytes' => $size, 'sha256' => $hash, 'uploaded_by' => $actor->id,
                ])->save();

                $this->audit->log('techpack.uploaded', $style, ['enquiry_number' => $enquiry->enquiry_number, 'file' => $label, 'kind' => $kind, 'bytes' => $size], $actor);

                return $row;
            });
        } catch (Throwable $e) {
            Storage::disk('local')->delete($stored); // never leave an orphan file behind

            throw $e;
        }
    }

    /** @throws ValidationException */
    public function delete(StyleFile $file, User $actor): void
    {
        $path = DB::transaction(function () use ($file, $actor) {
            $style = Style::query()->findOrFail($file->style_id);
            $enquiry = Enquiry::query()->whereKey($style->enquiry_id)->lockForUpdate()->firstOrFail();

            if (in_array($enquiry->status, [Enquiry::STATUS_CONVERTED, Enquiry::STATUS_CLOSED], true)) {
                throw ValidationException::withMessages(['file' => 'Files can no longer change because the enquiry is '.strtolower($enquiry->statusLabel()).'.']);
            }

            $row = StyleFile::query()->whereKey($file->id)->lockForUpdate()->first();

            if ($row === null) {
                return null; // already deleted by someone else
            }

            $row->delete();
            $this->audit->log('techpack.deleted', $style, ['enquiry_number' => $enquiry->enquiry_number, 'file' => $row->original_name], $actor);

            return $row->stored_path;
        });

        $path !== null && Storage::disk('local')->delete($path);
    }

    /** Download name: the label with unsafe characters removed. */
    public function downloadName(StyleFile $file): string
    {
        return $this->label($file->original_name);
    }

    private function detect(string $path): string
    {
        $finfo = new \finfo(FILEINFO_MIME_TYPE);

        return (string) $finfo->file($path);
    }

    private function isOfficePackage(string $path, string $ext): bool
    {
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            return false;
        }

        $ok = $zip->locateName('[Content_Types].xml') !== false
            && $zip->locateName($ext === 'xlsx' ? 'xl/workbook.xml' : 'word/document.xml') !== false;
        $zip->close();

        return $ok;
    }

    /** Keeps letters, digits, space and . _ - ( ); never a path; at most 120 characters, extension kept. */
    private function label(string $name): string
    {
        $base = basename(str_replace('\\', '/', $name));
        $base = preg_replace('/[^\p{L}\p{N} ._()\-]+/u', '_', $base) ?? '';
        $base = trim($base, " ._");

        if (mb_strlen($base) > 120) {
            $ext = pathinfo($base, PATHINFO_EXTENSION);
            $base = mb_substr(pathinfo($base, PATHINFO_FILENAME), 0, 110).($ext !== '' ? '.'.$ext : '');
        }

        return $base === '' ? 'file' : $base;
    }
}
