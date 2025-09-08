<?php

namespace App\Http\Controllers\Api\V1\Dashboard\Admins;

use App\Actions\ToggleActive;
use App\Events\Api\Admin\AdminCreated;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Admin\StoreAdminRequest;
use App\Http\Requests\V1\Admin\UpdateAdminRequest;
use App\Http\Resources\V1\Admins\AdminResource;
use App\Models\User;
use App\Services\V1\Media\UpdateImageService;
use App\Services\V1\Media\UploadImageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class AdminsController extends Controller
{
    public function __construct(
        private readonly UploadImageService $uploader,
        private readonly UpdateImageService $updater,
    ) {}

    public function index(): JsonResponse
    {
        $users = User::query()
            ->with(['media','roles'])
            ->paginate(10);

        return $this->apiResponse(
            'success Data return',
            __('admins.responses.index'),
            null,
            AdminResource::collection($users),
            200
        );
    }

    public function show(Request $request,User $admin): JsonResponse
    {
        $data = $admin->load(['media', 'roles']);
        
        return $this->apiResponse(
            'success Data return',
            __('admins.responses.show'),
            null,
            new AdminResource($data),
            200
        );
    }
    public function store(StoreAdminRequest $request): JsonResponse
    {
        $data = $request->safe()->except(['image','role']);
        $password = Str::random(8);
        $data['password'] = bcrypt($password);

        $Admin = User::query()->create($data);

        try {
            event(new AdminCreated($Admin,$password));
        }catch (\Throwable $e){
            report($e);
            Log::error('can\'t fire event AdminCreated',['error' => $e]);
        }

        if ($request->hasFile('image')) {
            $this->uploader->handle(
                model: $Admin,
                file: $request->file('image')
            );
        }
        if ($request->has('role')){
            $Admin->assignRole($request->role);
        }

        return $this->apiResponse(
            'success Data return',
            __('admins.responses.create'),
            null,
            new AdminResource($Admin->load('media')),
            201
        );
    }

    public function update(UpdateAdminRequest $request, User $admin): JsonResponse
    {
        $admin->update($request->safe()->except(['image','role']));

        if ($request->hasFile('image')) {
            $this->updater->handle(
                model: $admin,
                file: $request->file('image'),
                collection: config('media.defaults.collection', 'images'),
                replaceMediaId: $request->integer('media_id') ?: null
            );
        }

        if ($request->has('role')){
            $admin->syncRoles($request->role);
        }

        return $this->apiResponse(
            'success Data return',
            __('admins.responses.update'),
            null,
            new AdminResource($admin->load('media')),
            200
        );
    }

    public function updateStatus(User $admin, ToggleActive $toggle): JsonResponse
    {
        $value = request()->has('value') ? (bool) request()->boolean('value') : null;
        $toggle->toggle($admin, $value);

        $data =$admin->refresh();
        $current = (bool) $admin->is_active;

        return $this->apiResponse(
            'success Data return',
            $current ? __('app.responses.active') : __('app.responses.inactive'),
            null,
            new AdminResource($data),
            200
        );
    }
}
