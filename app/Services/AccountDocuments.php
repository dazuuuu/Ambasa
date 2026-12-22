<?php
namespace App\Services;

use DomainException;

final class AccountDocuments
{
    public static function save(array $input, array $files): array
    {
        $number = trim((string)($input['id_number'] ?? ''));
        if ($number === '' || mb_strlen($number) > 30) {
            throw new DomainException('Enter an ID number of up to 30 characters.');
        }
        $documents = ['id_number' => $number];
        try {
            foreach (['id_document' => 'ID document', 'passport' => 'passport'] as $key => $label) {
                $file = $files[$key] ?? null;
                $types = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];
                if (($file['error'] ?? null) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])
                    || $file['size'] > 5 * 1024 * 1024 || !in_array(mime_content_type($file['tmp_name']), $types, true)
                    || !($path = id_picture_upload($file, $key))) {
                    throw new DomainException("Upload a valid $label (JPG, PNG, WebP or PDF up to 5 MB).");
                }
                $documents[$key.'_path'] = $path;
            }
        } catch (\Throwable $error) {
            self::discard($documents);
            throw $error;
        }
        return $documents;
    }

    public static function discard(array $documents): void
    {
        foreach (['id_document_path', 'passport_path'] as $key) {
            if (isset($documents[$key])) unlink(BASE_PATH.'/storage/uploads/staff/'.$documents[$key]);
        }
    }
}
