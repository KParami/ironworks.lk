<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Files\Models\StoredFile;
use App\Domain\Files\Services\FileService;
use App\Domain\Files\Support\FilePurpose;
use App\Http\Controllers\Controller;
use App\Support\ActorContext;
use App\Support\Api\DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Private files (docs/api/openapi: Files). Thin: all rules live in FileService. */
class FileController extends Controller
{
    public function __construct(private readonly FileService $files) {}

    public function createIntent(Request $request): JsonResponse
    {
        $ctx = $request->attributes->get(ActorContext::class);
        $data = $request->validate([
            'purpose' => ['required', Rule::enum(FilePurpose::class)],
            'mime' => ['required', Rule::in(['image/jpeg', 'image/png', 'image/webp', 'application/pdf'])],
            'size_bytes' => ['required', 'integer', 'min:1', 'max:'.(int) config('ironworks.files.max_bytes')],
        ]);
        $intent = $this->files->createIntent($ctx->user, $ctx->actor, FilePurpose::from($data['purpose']), $data['mime'], (int) $data['size_bytes']);

        return response()->json([
            'file' => $intent['file']->toApi(),
            'upload_url' => $intent['upload_url'],
            'method' => 'PUT',
            'expires_at' => $intent['expires_at']->utc()->toIso8601String(),
        ], 201);
    }

    public function upload(Request $request, string $fileId): JsonResponse
    {
        $file = StoredFile::query()->find($fileId) ?? throw new DomainException('not_found', 404);
        $boundUser = (string) $request->query('u', '');
        if (! hash_equals($boundUser, (string) $request->user()->id)) {
            throw new DomainException('not_found', 404);
        }

        return response()->json($this->files->receiveContent($request->user(), $file, $request->getContent())->toApi());
    }

    public function show(Request $request, string $fileId): JsonResponse
    {
        $ctx = $request->attributes->get(ActorContext::class);

        return response()->json($this->files->show($ctx->user, $ctx->actor, $fileId)->toApi());
    }

    public function downloadUrl(Request $request, string $fileId): JsonResponse
    {
        $ctx = $request->attributes->get(ActorContext::class);
        $link = $this->files->downloadUrl($ctx->user, $ctx->actor, $fileId);

        return response()->json(['url' => $link['url'], 'expires_at' => $link['expires_at']->utc()->toIso8601String()]);
    }

    public function download(Request $request, string $fileId): StreamedResponse
    {
        $file = $this->files->fileForDownload($request->user(), $fileId, (string) $request->query('u', ''));
        $disk = Storage::disk((string) config('ironworks.files.disk'));
        $extension = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'application/pdf' => 'pdf'][$file->mime];
        $disposition = $file->mime === 'application/pdf' ? 'attachment' : 'inline';

        return $disk->response((string) $file->storage_key, "ironworks-{$file->id}.{$extension}", [
            'Content-Type' => $file->mime, // the validated type, never what the client claimed later
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox",
            'Cache-Control' => 'no-store, private',
            'Cross-Origin-Resource-Policy' => 'same-origin',
        ], $disposition);
    }
}
