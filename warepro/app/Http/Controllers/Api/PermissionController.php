<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\PermissionResource;
use App\Models\Permission;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class PermissionController extends Controller
{
    /**
     * List every permission a role can be given.
     */
    public function __invoke(): AnonymousResourceCollection
    {
        return PermissionResource::collection(Permission::query()->orderBy('group')->orderBy('key')->get());
    }
}
