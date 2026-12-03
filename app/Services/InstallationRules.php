<?php
declare(strict_types=1);

namespace App\Services;

/** HOSTED EDITION ONLY. Reads a self-hosted installation's check-ins and says how it is doing. Pure. */
final class InstallationRules
{
    public const ONLINE_HOURS = 12;

    /** @return array{state:string,label:string,class:string,detail:string} */
    public static function health(?string $lastCheckUtc, int $isActive, string $tokenStatus, int $now): array
    {
        if ($isActive !== 1) {
            return ['state' => 'released', 'label' => 'Released', 'class' => 'secondary', 'detail' => 'The domain was released; the token can be used elsewhere.'];
        }
        if (in_array($tokenStatus, ['revoked', 'suspended', 'expired'], true)) {
            return ['state' => 'blocked', 'label' => ucfirst($tokenStatus), 'class' => 'danger', 'detail' => 'The copy is locked at its next check.'];
        }
        $t = $lastCheckUtc !== null ? strtotime($lastCheckUtc . ' UTC') : false;
        if ($t === false) {
            return ['state' => 'never', 'label' => 'Never checked', 'class' => 'warning', 'detail' => 'Activated but has not checked in since.'];
        }
        $age = $now - $t;
        if ($age <= self::ONLINE_HOURS * 3600) {
            return ['state' => 'online', 'label' => 'Online', 'class' => 'success', 'detail' => 'Checked in within the last ' . self::ONLINE_HOURS . ' hours.'];
        }
        if ($age <= LicenseProtocol::VALID_SECONDS) {
            return ['state' => 'quiet', 'label' => 'Quiet', 'class' => 'warning', 'detail' => 'Missed check-ins. Their cron job or internet may be down; it locks after 3 days of silence.'];
        }
        return ['state' => 'lapsed', 'label' => 'Locked (silent)', 'class' => 'danger', 'detail' => 'No check-in for over 3 days, so the copy has locked itself until it reaches your server again.'];
    }

    /** @param array<int,array{state:string}> $rows @return array<string,int> */
    public static function counts(array $rows): array
    {
        $c = ['online' => 0, 'quiet' => 0, 'lapsed' => 0, 'blocked' => 0, 'never' => 0, 'released' => 0];
        foreach ($rows as $r) {
            $c[$r['state']]++;
        }
        return $c;
    }
}
