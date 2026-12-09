<?php
namespace Bilvask\Subscriptions;

/** Pure commercial rules: money is integer øre; instants are UTC timestamps. */
final class Rules {
    public static function local(int $at): \DateTimeImmutable {
        return (new \DateTimeImmutable('@'.$at))->setTimezone(new \DateTimeZone('Atlantic/Faroe'));
    }
    public static function period(int $at): array {
        $d = self::local($at);
        $start = $d->modify('first day of this month')->setTime(0, 0);
        return ['key'=>$d->format('Y-m'), 'start'=>$start->getTimestamp(), 'end'=>$start->modify('+1 month')->getTimestamp()];
    }
    public static function quote(int $gross, int $at, int $percent = 0): array {
        if ($gross <= 0 || $percent < 0 || $percent >= 100) throw new \DomainException('No free periods or invalid prices.');
        $d = self::local($at);
        $days = (int)$d->format('t');
        $remaining = $days - (int)$d->format('j') + 1;
        $amount = self::roundRatio($gross * $remaining * (100-$percent), $days * 100);
        if ($amount < 1) throw new \DomainException('Discount produces a zero payable amount.');
        return self::period($at) + ['amount'=>$amount, 'regular'=>$gross, 'percent'=>$percent,
            'coverage_start'=>$d->setTime(0,0)->getTimestamp(),
            'expires'=>min($at+1800, $d->modify('+1 day')->setTime(0,0)->getTimestamp()),
            'vat'=>self::roundRatio($amount,5)];
    }
    public static function roundRatio(int $numerator, int $denominator): int {
        if ($denominator <= 0 || $numerator < 0) throw new \DomainException('Invalid money calculation.');
        return intdiv($numerator + intdiv($denominator, 2), $denominator);
    }
    public static function monthly(int $gross, int $percent): int {
        if ($gross <= 0 || $percent < 0 || $percent >= 100) throw new \DomainException('No free periods.');
        $n = self::roundRatio($gross*(100-$percent),100);
        if ($n < 1) throw new \DomainException('Zero payable amount.');
        return $n;
    }
    public static function cancellationEnd(int $at): int {
        return self::local($at)->modify('first day of this month')->setTime(0,0)->modify('+2 months')->getTimestamp();
    }
    public static function priceEffective(int $notified): int {
        return self::cancellationEnd($notified);
    }
    public static function pin(string $value): string {
        if (!preg_match('/^[0-9]{6}$/D', $value)) throw new \DomainException('Kotan skal hava seks tøl.');
        return $value;
    }
    public static function discount(array $campaign, string $audience, int $due): int {
        if (empty($campaign['enabled']) || !in_array($campaign['audience']??'', [$audience,'both'],true)) return 0;
        return $due >= ($campaign['start']??PHP_INT_MAX) && $due < ($campaign['end']??0) ? (int)$campaign['percent'] : 0;
    }
    /** Conservative eligible retry classification. Unknown declines require review. */
    public static function retryAllowed(array $p): bool {
        foreach (array_reverse($p['operations']??[]) as $op) {
            if (in_array($op['type']??'',['authorize','recurring'],true) && empty($op['pending'])) {
                return ($op['qp_status_code']??'')==='40000' && (string)($op['aq_status_code']??'')==='40413';
            }
        }
        return false;
    }
    public static function captured(array $p): int {
        $sum = 0;
        foreach ($p['operations']??[] as $o) {
            if (empty($o['pending']) && ($o['qp_status_code']??'')==='20000') {
                if (($o['type']??'')==='capture') $sum += (int)$o['amount'];
                if (($o['type']??'')==='refund') $sum -= (int)$o['amount'];
            }
        }
        return $sum;
    }
    public static function retrySlot(int $due, int $now, int $consumed): int {
        if ($now >= $due+259200) return 0;
        $slot = $now >= $due+172800 ? 2 : ($now >= $due+86400 ? 1 : 0);
        return $slot > $consumed ? $slot : 0;
    }
}
