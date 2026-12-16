<?php

declare(strict_types=1);

namespace Earjon\Security;

use Closure;
use Earjon\Http\HttpException;
use InvalidArgumentException;
use RuntimeException;

final class UploadedFileValidator
{
    private readonly Closure $uploadChecker;

    /** @param null|callable(string): bool $uploadChecker */
    public function __construct(?callable $uploadChecker = null)
    {
        $this->uploadChecker = $uploadChecker === null
            ? static fn (string $path): bool => is_uploaded_file($path)
            : Closure::fromCallable($uploadChecker);
    }

    /**
     * Validate a PHP upload record using the file's detected MIME type, not its client-supplied type.
     *
     * @param array<string, mixed> $upload
     * @param list<string> $allowedMimeTypes
     */
    public function validate(array $upload, array $allowedMimeTypes, int $maxBytes): ValidatedUpload
    {
        if ($maxBytes < 1 || $allowedMimeTypes === []) {
            throw new InvalidArgumentException('Upload validation requires allowed MIME types and a positive size limit.');
        }
        foreach ($allowedMimeTypes as $mimeType) {
            if (!is_string($mimeType) || preg_match('~^[a-z0-9][a-z0-9.+-]*/[a-z0-9][a-z0-9.+-]*$~iD', $mimeType) !== 1) {
                throw new InvalidArgumentException('Allowed upload MIME types must use type/subtype syntax.');
            }
        }

        $error = $upload['error'] ?? null;
        if (!is_int($error)) {
            throw new HttpException('The uploaded file record is invalid.', 400, 'invalid_upload');
        }
        if ($error !== UPLOAD_ERR_OK) {
            $tooLarge = in_array($error, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true);
            throw new HttpException(
                $tooLarge ? 'The uploaded file exceeds the size limit.' : 'The uploaded file could not be received.',
                $tooLarge ? 413 : 400,
                $tooLarge ? 'upload_too_large' : 'upload_failed'
            );
        }

        $path = $upload['tmp_name'] ?? null;
        $name = $upload['name'] ?? null;
        if (!is_string($path) || $path === '' || !is_string($name) || $name === ''
            || !is_file($path) || !($this->uploadChecker)($path)) {
            throw new HttpException('The uploaded file is invalid.', 400, 'invalid_upload');
        }
        $size = filesize($path);
        $declaredSize = $upload['size'] ?? null;
        if (!is_int($size) || !is_int($declaredSize) || $size !== $declaredSize) {
            throw new HttpException('The uploaded file size could not be verified.', 400, 'invalid_upload');
        }
        if ($size > $maxBytes) {
            throw new HttpException('The uploaded file exceeds the size limit.', 413, 'upload_too_large');
        }

        $fileInfo = new \finfo(FILEINFO_MIME_TYPE);
        $detectedMimeType = $fileInfo->file($path);
        if (!is_string($detectedMimeType) || $detectedMimeType === '') {
            throw new RuntimeException('The uploaded file MIME type could not be detected.');
        }
        $detectedMimeType = strtolower($detectedMimeType);
        $allowed = array_map('strtolower', $allowedMimeTypes);
        if (!in_array($detectedMimeType, $allowed, true)) {
            throw new HttpException('The uploaded file type is not allowed.', 415, 'upload_type_not_allowed');
        }

        $clientName = basename(str_replace('\\', '/', $name));
        if ($clientName === '' || $clientName === '.' || $clientName === '..') {
            throw new HttpException('The uploaded file name is invalid.', 400, 'invalid_upload');
        }

        return new ValidatedUpload($path, $clientName, $size, $detectedMimeType);
    }
}
