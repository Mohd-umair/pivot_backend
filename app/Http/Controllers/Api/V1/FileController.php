<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Contracts\Audit\SensitiveAccessLogger;
use App\Enums\SensitiveAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Files\StoreFileRequest;
use App\Http\Resources\FileResource;
use App\Models\StoredFile;
use App\Models\User;
use App\Services\Files\EmployeeFiles;
use App\Services\Files\FileAttachment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Employee attachments. Upload attaches in the same request; download checks
 * the right of the record the file hangs on (an ID copy needs employees.documents.reveal,
 * a health register medical.register.view) and EVERY download is written to
 * sensitive_access_logs. Files never have a public URL.
 */
final class FileController extends Controller
{
    public function __construct(
        private readonly EmployeeFiles $files,
        private readonly SensitiveAccessLogger $accessLog,
    ) {}

    public function store(StoreFileRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        /** @var UploadedFile $upload */
        $upload = $request->file('file');

        $file = $this->files->store($upload, $request->category(), $user);
        $this->files->attach($request->target(), $file);

        return (new FileResource($file))->response()->setStatusCode(201);
    }

    public function show(Request $request, StoredFile $file): StreamedResponse
    {
        /** @var User $user */
        $user = $request->user();
        $owner = $this->owner($file, $user);
        Gate::authorize($owner->viewPermission(), $owner->employee);

        $download = $request->boolean('download');
        $this->accessLog->record(SensitiveAction::DownloadFile, $user, $owner->employee, $request, [
            'file' => $file->public_id,
            'category' => $file->category->value,
            'disposition' => $download ? 'attachment' : 'inline',
        ]);

        return $this->files->response($file, $download);
    }

    public function destroy(Request $request, StoredFile $file): Response
    {
        /** @var User $user */
        $user = $request->user();
        $owner = $this->owner($file, $user);
        Gate::authorize($owner->editPermission(), $owner->employee);
        $this->files->detach($owner, $file);

        return response()->noContent();
    }

    /** Files of another company, unattached files and imports all answer 404. */
    private function owner(StoredFile $file, User $user): FileAttachment
    {
        abort_unless($file->company_id === $user->company_id, 404);

        return $this->files->ownerOf($file) ?? abort(404);
    }
}
