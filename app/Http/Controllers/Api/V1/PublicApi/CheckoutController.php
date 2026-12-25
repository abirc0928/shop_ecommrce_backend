<?php

namespace App\Http\Controllers\Api\V1\PublicApi;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Checkout\CheckoutRequest;
use App\Models\Order;
use App\Services\CheckoutService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

class CheckoutController extends Controller
{
    protected CheckoutService $checkoutService;

    public function __construct(CheckoutService $checkoutService)
    {
        $this->checkoutService = $checkoutService;
    }

    /**
     * Create a new order from customer's cart.
     */
    public function checkout(CheckoutRequest $request): JsonResponse
    {
        try {
            // Get authenticated customer ID.
            $userId = (int) $request->user()->id;

            // Get validated shipping information.
            $data = $request->validated();

            // Create pending order.
            $order = $this->checkoutService->checkout(
                $userId,
                $data
            );

            return response()->json([
                'status' => true,
                'message' => 'Order created successfully. Please complete your payment.',
                'data' => [
                    'order' => $order,
                ],
            ], 201);

        } catch (ValidationException $e) {

            throw $e;

        } catch (Throwable $e) {

            Log::error('Checkout failed', [
                'user_id' => $request->user()?->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'status' => false,
                'message' => 'Unable to process your order. Please try again.',
            ], 500);
        }
    }

    /**
     * Get authenticated customer's order details.
     */
    public function show(int $id): JsonResponse
    {
        $order = Order::with('items')
            ->where('user_id', auth()->id())
            ->findOrFail($id);

        return response()->json([
            'status' => true,
            'message' => 'Order details retrieved successfully.',
            'data' => [
                'order' => $order,
            ],
        ]);
    }
}
