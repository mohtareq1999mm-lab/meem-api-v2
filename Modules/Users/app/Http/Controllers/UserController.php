<?php

namespace Modules\Users\Http\Controllers;

use App\Enums\Permission;
use App\Enums\Role;
use App\Exceptions\MarvelException;
use App\Http\Controllers\CoreController;
use App\Traits\ApiResponse;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Modules\Users\Http\Requests\UserUpdateRequest;
use Modules\Users\Http\Resources\UserResource;
use Modules\Users\Repositories\UserRepository;

// Parity port of Marvel\Http\Controllers\UserController (legacy lines 66-86 constructor, 121-190 index, 242-254 show, 280-298 update, 352-368 me).
// Other methods land with their tickets.
class UserController extends CoreController
{
    use ApiResponse;

    public $repository;

    private bool $applicationIsValid;

    public function __construct(UserRepository $repository)
    {
        $this->repository = $repository;
        $this->applicationIsValid = $this->repository->checkIfApplicationIsValid();
        $this->middleware('permission:'.Permission::VIEW_USERS, ['only' => ['index', 'show']]);
        $this->middleware('permission:'.Permission::EDIT_USER, ['only' => ['update']]);
    }

    public function index(Request $request)
    {
        try {
            $filterUsers = $request->boolean('users');
            $filterAdmins = $request->boolean('admins');
            $filterTrash = $request->boolean('trash');
            $active = $request->boolean('active');
            $inActive = $request->boolean('in_active');
            $limit = min(max((int) ($request->limit ?: 15), 1), 100);
            $query = $this->repository->with(['permissions']);

            if ($filterTrash) {
                $query = $query->onlyTrashed();
            }

            if ($filterUsers) {
                $query = $query->where('type', 'user');
            } elseif ($filterAdmins) {
                $query = $query->where('type', 'admin');
            }

            if ($active) {
                $query = $query->where('is_active', true);
            }

            if ($inActive) {
                $query = $query->where('is_active', false);
            }

            if ($request->has('type')) {
                $query = $query->where('type', $request->query('type'));
            }

            if ($search = $request->query('search')) {
                $query = $query->where(function ($q) use ($search) {
                    $q->where('name', 'LIKE', "%{$search}%")
                        ->orWhere('email', 'LIKE', "%{$search}%");
                });
            }

            // SEC-009: allowlisted ordering (matches InvoiceController pattern) —
            // raw `order_by`/`sort` previously flowed straight into orderBy().
            $allowedOrderBy = ['created_at', 'name', 'email', 'id'];
            $requestedOrderBy = $request->query('order_by', 'created_at');
            $orderBy = in_array($requestedOrderBy, $allowedOrderBy, true) ? $requestedOrderBy : 'created_at';
            // NOTE: `limit` > 100 intentionally clamps to 100 (matches InvoiceController).
            $requestedSort = $request->query('sort', 'desc');
            $sort = (is_string($requestedSort) && strtolower($requestedSort) === 'asc') ? 'asc' : 'desc';
            $query = $query->orderBy($orderBy, $sort);

            $users = $query->paginate($limit)->withQueryString();
            $paginated = UserResource::collection($users)->response()->getData(true);

            return $this->apiResponse(USERS_LISTED_SUCCESSFULLY, 200, true, [
                'data' => $paginated['data'] ?? [],
                'page' => $users->currentPage(),
                'current_page' => $users->currentPage(),
                'from' => $users->firstItem() ?? 0,
                'to' => $users->lastItem() ?? 0,
                'last_page' => $users->lastPage(),
                'path' => $users->path(),
                'per_page' => $users->perPage(),
                'total' => $users->total(),
                'next_page_url' => $users->nextPageUrl() ?? '',
                'prev_page_url' => $users->previousPageUrl() ?? '',
                'last_page_url' => $users->url($users->lastPage()),
                'first_page_url' => $users->url(1),
            ]);
        } catch (MarvelException $e) {
            throw new MarvelException(NOT_FOUND);
        }
    }

    /**
     * @OA\Get(
     *     path="/users/{id}",
     *     operationId="getUser",
     *     tags={"User Management"},
     *     summary="Get User Details",
     *     description="Get a single user's full details. Requires SUPER_ADMIN permission.",
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(name="id", in="path", required=true, description="User ID", @OA\Schema(type="integer")),
     *
     *     @OA\Response(response=200, description="User retrieved successfully"),
     *     @OA\Response(response=401, description="Unauthenticated"),
     *     @OA\Response(response=403, description="Forbidden"),
     *     @OA\Response(response=404, description="User not found")
     * )
     */
    public function show($id)
    {
        try {

            $user = $this->repository->findOrFail($id);
            $user->load(['roles', 'permissions']);
            if ($user->type === 'user') {
                $user->load(['address']);
            }

            return $this->apiResponse(USER_FETCHED_SUCCESSFULLY, 200, true, UserResource::make($user));
        } catch (MarvelException $e) {
            throw new MarvelException(NOT_FOUND);
        }
    }

    /**
     * @OA\Put(
     *     path="/users/{id}",
     *     operationId="updateUser",
     *     tags={"User Management"},
     *     summary="Update User",
     *     description="Update user profile. SUPER_ADMIN can update any user; others can only update themselves.",
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(name="id", in="path", required=true, description="User ID", @OA\Schema(type="integer")),
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="name", type="string", example="Updated Name"),
     *             @OA\Property(property="email", type="string", format="email", example="updated@example.com"),
     *             @OA\Property(property="profile", type="object"),
     *             @OA\Property(property="address", type="array", @OA\Items(type="object"))
     *         )
     *     ),
     *
     *     @OA\Response(response=200, description="User updated successfully"),
     *     @OA\Response(response=401, description="Unauthenticated"),
     *     @OA\Response(response=403, description="Forbidden")
     * )
     */
    public function update(UserUpdateRequest $request, $id)
    {
        try {
            if ($request->user()->hasRole(Role::SUPER_ADMIN)) {
                $user = $this->repository->findOrFail($id);
                $updatedUser = $this->repository->updateUser($request, $user);

                return $this->apiResponse(USER_UPDATED_SUCCESSFULLY, 200, true, UserResource::make($updatedUser));
            } elseif ($request->user()->id == $id) {
                $user = $request->user();
                $updatedUser = $this->repository->updateUser($request, $user);

                return $this->apiResponse(USER_UPDATED_SUCCESSFULLY, 200, true, UserResource::make($updatedUser));
            }
            throw new AuthorizationException(NOT_AUTHORIZED);
        } catch (MarvelException $e) {
            throw new MarvelException(NOT_FOUND);
        }
    }

    /**
     * @OA\Get(
     *     path="/me",
     *     operationId="getCurrentUser",
     *     tags={"Authentication"},
     *     summary="Get Current User",
     *     description="Get the currently authenticated user's profile with wallet, addresses, and shop information",
     *     security={{"sanctum": {}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="User profile retrieved successfully",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="id", type="integer", example=1),
     *             @OA\Property(property="name", type="string", example="John Doe"),
     *             @OA\Property(property="email", type="string", example="john@example.com"),
     *             @OA\Property(property="role", type="string", example="customer"),
     *             @OA\Property(property="profile", type="object"),
     *             @OA\Property(property="wallet", type="object"),
     *             @OA\Property(property="address", type="array", @OA\Items(type="object"))
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated")
     * )
     */
    public function me(Request $request)
    {
        try {
            $user = $request->user();
            if (isset($user)) {
                $user = $this->repository
                    ->find($user->id);
                $user->role = $user->roles->first()?->name;
                $user->unsetRelation('roles');

                return $this->apiResponse(USER_PROFILE_RETRIEVED_SUCCESSFULLY, 200, true, UserResource::make($user));
            }
            throw new AuthorizationException(NOT_AUTHORIZED);
        } catch (MarvelException $e) {
            throw new MarvelException(NOT_AUTHORIZED);
        }
    }
}
