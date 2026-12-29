<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreCompanionRequest;
use App\Http\Resources\CompanionResource;
use App\Models\User;
use App\Services\TeamService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class CompanionController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $companions = $request->user()
            ->companions()
            ->orderBy('users.name')
            ->orderBy('users.id')
            ->get();

        return CompanionResource::collection($companions);
    }

    public function store(StoreCompanionRequest $request, TeamService $team): JsonResponse
    {
        $companion = $team->addCompanion($request->user(), $request->validated('code'));

        return (new CompanionResource($companion))->response()->setStatusCode(201);
    }

    public function destroy(Request $request, User $companion, TeamService $team): Response
    {
        $team->removeCompanion($request->user(), $companion);

        return response()->noContent();
    }
}
