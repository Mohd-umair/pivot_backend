<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Contracts\Auth\PermissionCatalog;
use App\Enums\MenuItemType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\MenuItemRequest;
use App\Http\Requests\Admin\ReorderMenuItemsRequest;
use App\Http\Resources\MenuItemResource;
use App\Models\User;
use App\Services\Menu\MenuManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Menu Manager (Admin > Settings > Menu), route group can:menu.manage.
 * Edits the menu_items rows only. Who sees what is still decided per user by
 * GET me/menu from each row's permission_key.
 */
final class MenuItemController extends Controller
{
    public function __construct(private readonly MenuManager $menu) {}

    /** The whole tree, inactive rows included (deleted rows: see trashed()). */
    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => MenuItemResource::tree($this->menu->tree($this->user($request)))]);
    }

    /** Deleted rows, for Restore. */
    public function trashed(Request $request): JsonResponse
    {
        return response()->json(['data' => MenuItemResource::collection($this->menu->trashed($this->user($request)))->resolve()]);
    }

    /** Pick-lists for the form: item types, permission catalog, app routes, icons. */
    public function options(PermissionCatalog $catalog): JsonResponse
    {
        return response()->json(['data' => [
            'types' => array_map(static fn (MenuItemType $t): array => ['value' => $t->value, 'label' => ucfirst($t->value)], MenuItemType::cases()),
            'permissions' => $catalog->grouped(),
            'routes' => array_values((array) config('menu.routes', [])),
            'icons' => array_values((array) config('menu.icons', [])),
        ]]);
    }

    public function store(MenuItemRequest $request): JsonResponse
    {
        $item = $this->menu->create($this->user($request), $request->itemAttributes());

        return (new MenuItemResource($item->refresh()))->response()->setStatusCode(201);
    }

    public function update(MenuItemRequest $request, int $menuItem): MenuItemResource
    {
        $actor = $this->user($request);
        $item = $this->menu->update($actor, $this->menu->find($actor, $menuItem), $request->itemAttributes());

        return new MenuItemResource($item->refresh());
    }

    public function destroy(Request $request, int $menuItem): Response
    {
        $actor = $this->user($request);
        $this->menu->delete($actor, $this->menu->find($actor, $menuItem));

        return response()->noContent();
    }

    public function restore(Request $request, int $menuItem): MenuItemResource
    {
        $actor = $this->user($request);

        return new MenuItemResource($this->menu->restore($actor, $this->menu->find($actor, $menuItem, withTrashed: true)));
    }

    /** Saves a drag-and-drop: new parent and position of each row sent. */
    public function reorder(ReorderMenuItemsRequest $request): JsonResponse
    {
        $actor = $this->user($request);
        $this->menu->reorder($actor, $request->moves());

        return response()->json(['data' => MenuItemResource::tree($this->menu->tree($actor))]);
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
