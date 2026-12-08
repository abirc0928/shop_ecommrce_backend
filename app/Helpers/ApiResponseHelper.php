<?php

namespace App\Helpers;

class ApiResponseHelper
{
    public static function success($data, string $message = "Success", int $statusCode = 200)
    {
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
