<?php

namespace App\Support;

use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Mime\MimeTypes;

/**
 * Parents' letters hold children's health data, so they are encrypted
 * (AES-256 with APP_KEY) on the private disk. Losing APP_KEY loses them.
 */
class EncryptedAttachment
{
    private const DISK = 'local';

    /**
     * Encrypt an uploaded letter into the directory; returns its path.
     */
    public static function store(UploadedFile $file, string $directory): string
    {
        $path = $directory.'/'.$file->hashName();

        if (! Storage::disk(self::DISK)->put($path, Crypt::encryptString($file->getContent()))) {
            throw new \RuntimeException('Surat gagal disimpan.');
        }

        return $path;
    }

    /**
     * Show a letter in the browser, decrypted and never cached.
     */
    public static function response(string $path): Response
    {
        $contents = Storage::disk(self::DISK)->get($path);
        abort_if($contents === null, 404);

        return response(Crypt::decryptString($contents), 200, [
            'Content-Type' => MimeTypes::getDefault()->getMimeTypes(pathinfo($path, PATHINFO_EXTENSION))[0] ?? 'application/octet-stream',
            'Content-Disposition' => 'inline; filename="'.basename($path).'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * Encrypt a letter saved before encryption; encrypted ones are left alone.
     */
    public static function encryptExisting(string $path): void
    {
        $contents = Storage::disk(self::DISK)->get($path);

        if ($contents !== null && ! Crypt::appearsEncrypted($contents)) {
            Storage::disk(self::DISK)->put($path, Crypt::encryptString($contents));
        }
    }
}
