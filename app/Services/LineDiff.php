<?php

namespace App\Services;

class LineDiff
{
    public static function compare(string $before, string $after): array
    {
        $a = explode("\n", $before);
        $b = explode("\n", $after);
        $n = count($a);
        $m = count($b);
        if ($n * $m > 160000) {
            return ['before' => array_map(fn ($l) => ['text' => $l, 'changed' => true], $a), 'after' => array_map(fn ($l) => ['text' => $l, 'changed' => true], $b)];
        }
        $dp = array_fill(0, $n + 1, array_fill(0, $m + 1, 0));
        for ($i = $n - 1; $i >= 0; $i--) {
            for ($j = $m - 1; $j >= 0; $j--) {
                $dp[$i][$j] = $a[$i] === $b[$j] ? 1 + $dp[$i + 1][$j + 1] : max($dp[$i + 1][$j], $dp[$i][$j + 1]);
            }
        }
        $left = [];
        $right = [];
        $i = 0;
        $j = 0;
        while ($i < $n || $j < $m) {
            if ($i < $n && $j < $m && $a[$i] === $b[$j]) {
                $left[] = ['text' => $a[$i++], 'changed' => false];
                $right[] = ['text' => $b[$j++], 'changed' => false];
            } elseif ($i < $n && ($j === $m || $dp[$i + 1][$j] >= $dp[$i][$j + 1])) {
                $left[] = ['text' => $a[$i++], 'changed' => true];
            } else {
                $right[] = ['text' => $b[$j++], 'changed' => true];
            }
        }

        return ['before' => $left, 'after' => $right];
    }
}
