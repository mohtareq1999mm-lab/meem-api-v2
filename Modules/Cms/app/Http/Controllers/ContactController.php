<?php

namespace Modules\Cms\Http\Controllers;

use App\Enums\Permission;
use App\Exceptions\MarvelException;
use App\Http\Controllers\CoreController;
use App\Traits\ApiResponse;
use Exception;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Cms\Http\Requests\ContactCreateReplayRequest;
use Modules\Cms\Http\Requests\ContactCreateRequest;
use Modules\Cms\Http\Resources\ContactCollection;
use Modules\Cms\Http\Resources\ContactResource;
use Modules\Cms\Models\Contact;
use Modules\Cms\Services\ContactService;

// Parity port of Marvel\Http\Controllers\ContactController
// (legacy packages/marvel/src/Http/Controllers/ContactController.php, all lines).
class ContactController extends CoreController
{
    use ApiResponse;

    public function __construct(private readonly ContactService $contactService)
    {
        $this->middleware('permission:'.Permission::VIEW_CONTACTS, ['only' => ['index']]);
        $this->middleware('permission:'.Permission::UPDATE_CONTACT, ['only' => ['show', 'sendReply']]);
        $this->middleware('permission:'.Permission::DELETE_CONTACT, ['only' => ['destroy', 'deleteAll']]);
        $this->middleware('permission:'.Permission::DELETE_READ_CONTACTS, ['only' => ['deleteAllReadContacts']]);
    }

    public function index(Request $request): JsonResponse
    {
        $limit = $request->limit ?? 15;

        $query = Contact::query();

        if ($request->boolean('read')) {
            $query->read();
        }
        if ($request->boolean('unread')) {
            $query->unread();
        }
        if ($request->boolean('replay')) {
            $query->replay();
        }

        $data = new ContactCollection($query->paginate($limit));

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, $data);
    }

    public function store(ContactCreateRequest $request): JsonResponse
    {
        $contact = $this->contactService->saveContact($request->only(['name', 'email', 'subject', 'message']));

        return $this->apiResponse(CONTACT_CREATED_SUCCESSFULLY, 201, true, ContactResource::make($contact));
    }

    public function show(string $id): JsonResponse
    {
        try {
            $contact = $this->contactService->markAsRead($id);

            return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, ContactResource::make($contact));
        } catch (ModelNotFoundException) {
            throw new MarvelException(NOT_FOUND);
        }
    }

    public function sendReply(ContactCreateReplayRequest $request, string $id): JsonResponse
    {
        try {
            $contact = $this->contactService->replyContact($request->only(['subject', 'message']), $id);

            return $this->apiResponse(REPLAY_SENT_SUCCESSFULLY, 200, true, ContactResource::make($contact));
        } catch (ModelNotFoundException) {
            throw new MarvelException(NOT_FOUND);
        }
    }

    public function destroy(string $id): JsonResponse
    {
        try {
            Contact::query()->findOrFail($id)->delete();

            return $this->apiResponse(CONTACT_DELETED_SUCCESSFULLY, 200, true);
        } catch (ModelNotFoundException) {
            throw new MarvelException(NOT_FOUND);
        }
    }

    public function deleteAll(): JsonResponse
    {
        try {
            $this->contactService->deleteAll();

            return $this->apiResponse(ALL_CONTACTS_DELETED_SUCCESSFULLY, 200, true);
        } catch (Exception) {
            return $this->apiResponse(COULD_NOT_DELETE_THE_RESOURCE, 500, false);
        }
    }

    public function deleteAllReadContacts(): JsonResponse
    {
        try {
            $this->contactService->deleteAllRead();

            return $this->apiResponse(ALL_READ_CONTACTS_DELETED_SUCCESSFULLY, 200, true);
        } catch (Exception) {
            return $this->apiResponse(COULD_NOT_DELETE_THE_RESOURCE, 500, false);
        }
    }
}
