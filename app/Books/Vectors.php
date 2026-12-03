<?php

namespace App\Books;

// The few vector sums the similarity search needs. Embeddings come back with length 1, so the dot product is the cosine.
class Vectors
{
    public static function dot(array $a, array $b): float
    {
        $sum = 0.0;
        foreach ($a as $i => $x) {
            $sum += $x * ($b[$i] ?? 0);
        }

        return $sum;
    }

    /** Several vectors as one: their average, scaled back to length 1. */
    public static function centroid(array $vectors): array
    {
        $n = count($vectors);
        $sum = array_fill(0, count($vectors[0]), 0.0);
        foreach ($vectors as $v) {
            foreach ($v as $i => $x) {
                $sum[$i] += $x / $n;
            }
        }
        $len = sqrt(self::dot($sum, $sum)) ?: 1;

        return array_map(fn ($x) => $x / $len, $sum);
    }

    /** @param array<int, array<float>> $pool id => vector @return array<int, float> id => similarity, best first, at most $limit */
    public static function nearest(array $query, array $pool, int $limit, float $min = 0.0): array
    {
        $scores = array_filter(array_map(fn ($v) => self::dot($query, $v), $pool), fn ($s) => $s >= $min);
        arsort($scores);

        return array_slice($scores, 0, $limit, true);
    }
}
