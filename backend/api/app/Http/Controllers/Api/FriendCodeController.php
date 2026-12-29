<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Services\FriendCodeGenerator;
use Illuminate\Http\Request;

class FriendCodeController extends Controller
{
    /**
     * Regenera el código de compañero del usuario autenticado.
     * El código anterior deja de existir; compañeros y membresías no cambian.
     */
    public function __invoke(Request $request, FriendCodeGenerator $codes): UserResource
    {
        $user = $request->user();
        $user->forceFill(['friend_code' => $codes->generate()])->save();

        return new UserResource($user);
    }
}
