<?php

namespace App\Http\Controllers\Mobile;

use App\Models\Shift;
use App\Services\CheckoutResolution;
use App\Services\MobileCheckout;
use App\Services\OrderException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CheckoutController
{
    public function __construct(private readonly MobileCheckout $checkout)
    {
    }

    public function capabilities(Request $request): JsonResponse
    {
        return $this->json(['checkout_enabled' => $this->enabled($request),
            'epoch' => CheckoutResolution::validEpoch(config('mobile_checkout.epoch')) ? config('mobile_checkout.epoch') : null,
            'cash_only' => true, 'offline_finalization' => false]);
    }

    public function currentShift(Request $request): JsonResponse
    {
        $user = $request->user();
        $shift = Shift::where('store_id', $user->store_id)->where('user_id', $user->id)
            ->where('status', 'open')->orderBy('id')->first();
        return $this->json(['shift' => $shift ? [
            'id' => $shift->id, 'opened_at' => $shift->opened_at->toISOString(),
            'sales' => (int) $shift->orders()->revenue()->sum('total'),
            'transactions' => $shift->orders()->revenue()->count(),
        ] : null]);
    }

    public function quote(Request $request): JsonResponse
    {
        abort_unless($this->enabled($request), 403);
        $this->assertEpoch($request);
        $data = $request->validate($this->rules());
        return $this->respond(fn () => ['quote' => $this->checkout->quote($request->user(), $data)]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless($this->enabled($request), 403);
        $this->assertEpoch($request);
        $data = $request->validate($this->rules() + [
            'request_key' => ['required', 'uuid'],
            'expected_total' => ['required', 'integer', 'min:1', 'max:100000000000'],
            'cash_tendered' => ['required', 'integer', 'min:1', 'max:100000000000'],
        ]);
        return $this->respond(fn () => $this->checkout->checkout($request->user(), $data));
    }

    public function show(Request $request, string $key): JsonResponse
    {
        // Reconciliation remains available even after the write feature is disabled.
        return $this->respond(fn () => $this->checkout->receipt($request->user(), $key));
    }

    public function abandon(Request $request, string $key): JsonResponse
    {
        abort_unless($request->user()->checkPermissionTo('create_order', 'web'), 403);
        // Recovery works even with writes disabled, but only on the current database.
        $this->assertEpoch($request);
        $request->validate(['confirm_no_sale' => ['required', 'accepted']]);
        return $this->respond(fn () => $this->checkout->abandon($request->user(), $key));
    }

    private function enabled(Request $request): bool
    {
        return (bool) config('mobile_checkout.enabled')
            && CheckoutResolution::validEpoch(config('mobile_checkout.epoch'))
            && $request->user()->checkPermissionTo('create_order', 'web');
    }

    private function assertEpoch(Request $request): void
    {
        abort_unless(CheckoutResolution::matchesEpoch(config('mobile_checkout.epoch'), $request->input('epoch')),
            409, 'Generasi server berubah atau belum dikonfigurasi. Rekonsiliasi melalui supervisor.');
    }

    private function rules(): array
    {
        return [
            'epoch' => ['required', 'uuid'],
            'shift_id' => ['required', 'integer', 'min:1'],
            'items' => ['required', 'array', 'list', 'min:1', 'max:100'],
            'items.*' => ['required', 'array:product_id,quantity'],
            'items.*.product_id' => ['required', 'integer', 'min:1', 'distinct'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:999'],
            'customer_id' => ['nullable', 'integer', 'min:1'],
            'discount_amount' => ['nullable', 'integer', 'min:0', 'max:100000000000'],
        ];
    }

    private function respond(callable $action): JsonResponse
    {
        try {
            return $this->json($action());
        } catch (OrderException $e) {
            return $this->json(['message' => $e->getMessage(), 'errors' => $e->errors], $e->status);
        }
    }

    private function json(array $data, int $status = 200): JsonResponse
    {
        return response()->json($data, $status)->header('Cache-Control', 'no-store, private');
    }
}
