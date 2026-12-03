<?php

namespace App\Http\Controllers;

use App\Models\Task;
use App\Models\TaskAttachment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Sirve un adjunto a usuarios autenticados. Imágenes y PDF se abren en el
 * navegador; el resto (y cualquiera con ?descargar=1) se descarga.
 */
class TaskAttachmentController extends Controller
{
    public function show(Request $request, Task $task, TaskAttachment $attachment): StreamedResponse
    {
        $disk = Storage::disk('local');
        abort_unless($disk->exists($attachment->path), 404);

        $inline = $attachment->isInline() && ! $request->boolean('descargar');

        return $disk->response($attachment->path, $attachment->name, [
            'Content-Type' => $inline ? $attachment->mime_type : 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=3600',
        ], $inline ? 'inline' : 'attachment');
    }
}
