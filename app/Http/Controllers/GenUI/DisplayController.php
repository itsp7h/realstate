<?php

namespace App\Http\Controllers\GenUI;

use App\GenUI\Display\DisplayService;
use App\Http\Controllers\Controller;
use App\Http\Requests\GenUI\AckDisplayRequest;
use App\Http\Requests\GenUI\PollDisplayRequest;
use App\Http\Requests\GenUI\RegisterDisplayRequest;
use App\Http\Requests\GenUI\UpdateDisplayRequest;
use App\Models\GenUI\Display;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Endpoints the in-app GenUI runtime calls. A display id alone is not a
 * credential: every call also needs the owning session AND the per-tab
 * secret issued at registration (header X-GenUI-Display-Secret).
 */
class DisplayController extends Controller
{
    public function __construct(private DisplayService $displays) {}

    public function register(RegisterDisplayRequest $request): JsonResponse
    {
        [$display, $secret] = $this->displays->register($request->user(), $request->validated());

        return response()->json([
            'display' => $display->summary(),
            'secret' => $secret,
            'interval_ms' => (int) config('genui.display.poll_interval_ms', 1500),
            'hidden_interval_ms' => (int) config('genui.display.poll_interval_hidden_ms', 10000),
        ], 201);
    }

    public function poll(PollDisplayRequest $request, Display $display): JsonResponse
    {
        $this->guard($request, $display);
        $data = $request->validated();

        return response()->json($this->displays->poll($display, (int) $data['after'], $data))
            ->header('Cache-Control', 'no-store');
    }

    public function ack(AckDisplayRequest $request, Display $display): JsonResponse
    {
        $this->guard($request, $display);
        $data = $request->validated();
        $event = $this->displays->ack($display, (int) $data['seq'], $data['state'], $data['diagnostics'] ?? []);
        abort_if($event === null, 404, 'Unknown event.');

        return response()->json(['seq' => $event->seq, 'status' => $event->status]);
    }

    public function update(UpdateDisplayRequest $request, Display $display): JsonResponse
    {
        $this->guard($request, $display);
        $data = $request->validated();
        if (isset($data['name'])) {
            $display->update(['name' => $data['name']]);
        }
        if (! empty($data['is_default'])) {
            $this->displays->makeDefault($display);
        }

        return response()->json(['display' => $display->fresh()->summary()]);
    }

    public function close(Request $request, Display $display): JsonResponse
    {
        $this->guard($request, $display);
        $this->displays->close($display);

        return response()->json(['closed' => true]);
    }

    public function index(Request $request): JsonResponse
    {
        return response()->json(['displays' => array_map(fn (Display $d) => $d->summary(), $this->displays->online($request->user()))]);
    }

    private function guard(Request $request, Display $display): void
    {
        // sendBeacon cannot set headers, so close() may carry the secret in the body.
        $secret = $request->header('X-GenUI-Display-Secret') ?? $request->input('secret');
        abort_unless($this->displays->verify($display, $request->user(), is_string($secret) ? $secret : null), 404);
    }
}
