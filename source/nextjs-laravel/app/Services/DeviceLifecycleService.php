<?php

namespace App\Services;

use App\Models\CustodyRecord;
use App\Models\DevicePassport;
use App\Models\DeviceUnit;
use App\Models\LifecycleCycle;
use App\Models\PassportVersion;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DeviceLifecycleService
{
    public function startSecondLife(string $deviceUnitId, array $snapshotData = []): array
    {
        return DB::transaction(function () use ($deviceUnitId, $snapshotData) {
            $device = DeviceUnit::with(['passport.versions', 'identifiers'])
                ->whereKey($deviceUnitId)
                ->lockForUpdate()
                ->firstOrFail();
            $passport = $device->passport;
            $cycles = LifecycleCycle::where('device_unit_id', $deviceUnitId)
                ->lockForUpdate()
                ->orderByDesc('cycle_number')
                ->get();

            if (! $passport || $cycles->isEmpty()) {
                throw ValidationException::withMessages([
                    'device_unit_id' => ['Thiết bị chưa có chu kỳ vòng đời đầu tiên.'],
                ]);
            }

            $oldCycle = $cycles->first();
            if ((int) $oldCycle->cycle_number >= 2) {
                throw ValidationException::withMessages([
                    'device_unit_id' => ['Thiết bị đã bắt đầu vòng đời thứ hai.'],
                ]);
            }

            $oldCycle->update([
                'status' => 'COMPLETED',
                'snapshot_data' => array_merge($oldCycle->snapshot_data ?? [], [
                    'anonymized' => true,
                    'anonymized_at' => now()->toIso8601String(),
                ]),
            ]);
            PassportVersion::where('passport_id', $passport->passport_id)
                ->where('status', 'ACTIVE')
                ->update(['status' => 'FROZEN', 'frozen_at' => now()]);
            CustodyRecord::where('device_unit_id', $deviceUnitId)
                ->whereNull('anonymized_at')
                ->update([
                    'holder_type' => 'ANONYMIZED',
                    'holder_id' => $deviceUnitId,
                    'anonymized_at' => now(),
                ]);

            $cycleNumber = (int) $oldCycle->cycle_number + 1;
            $cycle = LifecycleCycle::create([
                'device_unit_id' => $deviceUnitId,
                'cycle_number' => $cycleNumber,
                'current_stage' => 'TRADE_IN',
                'status' => 'ACTIVE',
                'snapshot_data' => array_merge($snapshotData, [
                    'cycle_number' => $cycleNumber,
                    'device_unit_id' => $deviceUnitId,
                    'identifiers' => $device->identifiers->map->only(['serial_number', 'imei'])->values()->all(),
                ]),
            ]);
            $passport->update(['current_version' => $cycleNumber, 'status' => 'VERIFIED']);
            $version = PassportVersion::create([
                'passport_id' => $passport->passport_id,
                'lifecycle_cycle_id' => $cycle->cycle_id,
                'version_number' => $cycleNumber,
                'snapshot_data' => array_merge($snapshotData, [
                    'cycle_number' => $cycleNumber,
                    'device_unit_id' => $deviceUnitId,
                    'identifiers' => $device->identifiers->map->only(['serial_number', 'imei'])->values()->all(),
                ]),
                'status' => 'ACTIVE',
            ]);

            return compact('device', 'cycle', 'passport', 'version');
        });
    }
}
