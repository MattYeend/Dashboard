<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\Attachments\StoreAttachmentRequest;
use App\Models\Attachment;
use App\Services\Attachments\ManagementService;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AttachmentController extends Controller
{
    use AuthorizesRequests;

    /**
     * Inject the required services into the controller.
     */
    public function __construct(
        protected readonly ManagementService $management,
    ) {}

    /**
     * Store a newly uploaded attachment.
     *
     * Validation (including MIME and size checks) and authorisation are
     * handled upstream by StoreAttachmentRequest.
     */
    public function store(StoreAttachmentRequest $request): JsonResponse|RedirectResponse
    {
        $attachment = $this->management->store($request);

        if ($request->wantsJson()) {
            return response()->json($attachment, 201);
        }

        return redirect()
            ->back()
            ->with(
                'success',
                'Attachment uploaded.'
            );
    }

    /**
     * Download an attachment's file.
     *
     * The file is streamed from the private disk, never a public URL,
     * and gated by the 'download' policy on every request.
     */
    public function download(Attachment $attachment): StreamedResponse
    {
        $this->authorize(
            'download',
            $attachment
        );

        /** @var FilesystemAdapter $disk */
        $disk = Storage::disk(Attachment::DISK);

        return $disk->download(
            $attachment->disk_path,
            $attachment->original_filename,
        );
    }

    /**
     * Soft delete an attachment.
     *
     * Authorises via the 'delete' policy before proceeding.
     */
    public function destroy(
        Request $request,
        Attachment $attachment
    ): JsonResponse|RedirectResponse {
        $this->authorize(
            'delete',
            $attachment
        );

        $this->management->destroy(
            $attachment,
            $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->back()
            ->with(
                'success',
                'Attachment deleted.'
            );
    }
}
