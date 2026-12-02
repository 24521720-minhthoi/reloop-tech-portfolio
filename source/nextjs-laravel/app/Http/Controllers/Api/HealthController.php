<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

class HealthController extends Controller
{
    public function __invoke(): JsonResponse
    {
        try {
            DB::select('SELECT 1');
            if (! Schema::hasTable('customer_addresses') || ! Schema::hasTable('listings')) {
                return $this->errorResponse('Cơ sở dữ liệu chưa được cập nhật.', null, 503);
            }

            return $this->successResponse(['status' => 'ok', 'service' => 'reloop-api'], 'Máy chủ sẵn sàng.');
        } catch (Throwable $exception) {
            report($exception);
            return $this->errorResponse('Máy chủ chưa sẵn sàng. Vui lòng thử lại sau.', null, 503);
        }
    }
}
