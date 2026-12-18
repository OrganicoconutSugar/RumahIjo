<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StoreComputerComponentRequest;
use App\Http\Requests\Api\UpdateComputerComponentRequest;
use App\Http\Resources\ComputerComponentResource;
use App\Models\ComputerComponent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class ComputerComponentController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $type = trim((string) $request->query('type', ''));
        $search = trim((string) $request->query('search', ''));

        $components = ComputerComponent::query()
            ->when($type !== '', fn ($query) => $query->where('type', $type))
            ->when($search !== '', fn ($query) => $query->where('name', 'like', '%'.$search.'%'))
            ->latest('id')
            ->get();

        return ComputerComponentResource::collection($components);
    }

    public function show(ComputerComponent $computerComponent): ComputerComponentResource
    {
        return new ComputerComponentResource($computerComponent);
    }

    public function store(StoreComputerComponentRequest $request): JsonResponse
    {
        $component = ComputerComponent::query()->create(
            $request->safe()->only(['name', 'type', 'price']),
        );

        return (new ComputerComponentResource($component))
            ->response()
            ->setStatusCode(201);
    }

    public function update(
        UpdateComputerComponentRequest $request,
        ComputerComponent $computerComponent,
    ): ComputerComponentResource {
        $computerComponent->update($request->safe()->only(['name', 'type', 'price']));

        return new ComputerComponentResource($computerComponent->refresh());
    }

    public function destroy(ComputerComponent $computerComponent): Response
    {
        $computerComponent->delete();

        return response()->noContent();
    }
}
