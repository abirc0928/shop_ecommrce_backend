<?php

namespace App\Helpers;

use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ApiResponseHelper
{
    public static function success($data, string $message = "Success", int $statusCode = 200)
    {
        if ($data instanceof AnonymousResourceCollection && $data->resource instanceof \Illuminate\Pagination\AbstractPaginator) {
            $response = $data->response()->getData(true);

            return response()->json([
                'status' => true,
                'message' => $message,
                'data' => $response['data'],
                'meta' => $response['meta'],
                'links' => $response['links'],
            ], $statusCode);
        }

        return response()->json([
            'status' => true,
            'message' => $message,
            'data' => $data,
        ], $statusCode);
    }

    public static function error(string $message = "Something went wrong", $errors = null, int $statusCode = 400)
    {
        return response()->json([
            'status' => false,
            'message' => $message,
            'errors' => $errors,
        ], $statusCode);
    }
}
