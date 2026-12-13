<?php

namespace App\Http\Controllers\GenUI;

use App\GenUI\Assets\AssetRegistry;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

class AssetController extends Controller
{
    public function show(Request $request, AssetRegistry $assets, string $ref): Response
    {
        $file = $assets->locate($ref, $request->user(), $request->boolean('thumb'));
        abort_if($file === null, 404);

        return Storage::disk($file['disk'])->response($file['path'], null, [
            'Content-Type' => $file['mime'],
            'Cache-Control' => 'private, max-age=600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
