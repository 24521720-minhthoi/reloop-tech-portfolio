<?php

namespace App\Repositories\Contracts;

use App\Models\Inspection;
use App\Models\Payout;
use App\Models\TradeInRequest;
use App\Models\Valuation;
use Illuminate\Database\Eloquent\Collection;

interface TradeInRepositoryInterface
{
    public function getPendingQueue(): Collection;

    public function findRequestById(string $requestId): ?TradeInRequest;

    public function findValuationById(string $valuationId): ?Valuation;

    public function findPayoutById(string $payoutId): ?Payout;

    public function createTradeInRequest(string $userId, array $data): TradeInRequest;

    public function calculatePreliminaryPrice(int $modelId, array $attributes = []): float;

    public function createInspection(array $data): Inspection;

    public function addTestResult(string $inspectionId, array $resultData): void;

    public function recordGradeAssessment(string $inspectionId, int $policyId, string $gradeCode): void;

    public function createValuation(string $inspectionId, float $finalPrice, int $validHours = 48): mixed;

    public function respondToValuation(string $identifier, string $decision, string $userId, ?string $reason = null, array $returnDetails = [], ?string $expectedValuationId = null): array;

    public function getPayouts(?string $status = null): Collection;

    public function approvePayout(string $payoutId, string $adminId, array $deviceData = []): array;
}
