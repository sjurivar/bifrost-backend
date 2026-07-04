<?php

declare(strict_types=1);

namespace App\Support;

/** Rangering per konkurranseklasse (NJFF poeng / DFS treff). */
final class CompetitionRanking
{
    /**
     * @param array<string, mixed> $competition
     * @param list<array<string, mixed>> $rows
     * @return list<array{participant_id: int, place: int}>
     */
    public static function rank(array $competition, array $rows): array
    {
        $mode = strtolower(trim((string) ($competition['scoring_mode'] ?? 'njff')));
        $order = self::parseFigureOrder($competition['tiebreaker_figure_order'] ?? null);

        usort($rows, static function (array $a, array $b) use ($mode, $order): int {
            $cmp = $mode === 'dfs'
                ? self::compareDfs($a, $b, $order)
                : self::compareNjff($a, $b, $order);
            if ($cmp !== 0) {
                return $cmp;
            }

            return ((int) ($a['participant_id'] ?? 0)) <=> ((int) ($b['participant_id'] ?? 0));
        });

        $out = [];
        foreach ($rows as $idx => $row) {
            $out[] = [
                'participant_id' => (int) ($row['participant_id'] ?? 0),
                'place' => $idx + 1,
            ];
        }

        return $out;
    }

    /** @param array<string, mixed> $a @param array<string, mixed> $b */
    private static function compareNjff(array $a, array $b, array $figureOrder): int
    {
        $cmpScore = ((float) ($b['score'] ?? 0.0) <=> (float) ($a['score'] ?? 0.0));
        if ($cmpScore !== 0) {
            return $cmpScore;
        }

        for ($h = 5; $h >= 0; $h--) {
            $aHold = self::holdAt($a['score_breakdown'] ?? null, $h);
            $bHold = self::holdAt($b['score_breakdown'] ?? null, $h);
            $cmpPoeng = ($bHold['poeng'] <=> $aHold['poeng']);
            if ($cmpPoeng !== 0) {
                return $cmpPoeng;
            }
            $cmpTreff = ($bHold['treff'] <=> $aHold['treff']);
            if ($cmpTreff !== 0) {
                return $cmpTreff;
            }
            $cmpInner = ($bHold['innertreff'] <=> $aHold['innertreff']);
            if ($cmpInner !== 0) {
                return $cmpInner;
            }
        }

        return TiebreakerLexicographic::compareDescending(
            $a['tiebreaker_poeng'] ?? null,
            $b['tiebreaker_poeng'] ?? null,
        );
    }

    /** @param array<string, mixed> $a @param array<string, mixed> $b */
    private static function compareDfs(array $a, array $b, array $figureOrder): int
    {
        $cmpHits = ((int) ($b['total_hits'] ?? 0) <=> (int) ($a['total_hits'] ?? 0));
        if ($cmpHits !== 0) {
            return $cmpHits;
        }
        $cmpInner = ((int) ($b['total_inner_hits'] ?? 0) <=> (int) ($a['total_inner_hits'] ?? 0));
        if ($cmpInner !== 0) {
            return $cmpInner;
        }

        for ($h = 5; $h >= 0; $h--) {
            $aHold = self::holdAt($a['score_breakdown'] ?? null, $h);
            $bHold = self::holdAt($b['score_breakdown'] ?? null, $h);
            $cmpFigureHits = ($bHold['treff'] <=> $aHold['treff']);
            if ($cmpFigureHits !== 0) {
                return $cmpFigureHits;
            }
            $cmpFigureInner = ($bHold['innertreff'] <=> $aHold['innertreff']);
            if ($cmpFigureInner !== 0) {
                return $cmpFigureInner;
            }
        }

        return TiebreakerLexicographic::compareDescending(
            $a['tiebreaker_poeng'] ?? null,
            $b['tiebreaker_poeng'] ?? null,
        );
    }

    /** @return array{treff: int, innertreff: int, poeng: int} */
    private static function holdAt(mixed $breakdown, int $zeroBasedIndex): array
    {
        $holds = self::holdsList($breakdown);
        $item = $holds[$zeroBasedIndex] ?? null;
        if (!is_array($item)) {
            return ['treff' => 0, 'innertreff' => 0, 'poeng' => 0];
        }
        $treff = (int) ($item['treff'] ?? 0);
        $inner = (int) ($item['innertreff'] ?? 0);
        $poeng = (int) ($item['poeng'] ?? ($treff * 3 + $inner * 2));

        return ['treff' => $treff, 'innertreff' => $inner, 'poeng' => $poeng];
    }

    /** @return list<array<string, mixed>> */
    private static function holdsList(mixed $breakdown): array
    {
        if (!is_array($breakdown)) {
            if (is_string($breakdown) && $breakdown !== '') {
                $decoded = json_decode($breakdown, true);

                return self::holdsList(is_array($decoded) ? $decoded : null);
            }

            return [];
        }
        if (isset($breakdown['holds_normalized']) && is_array($breakdown['holds_normalized'])) {
            return array_values(array_slice($breakdown['holds_normalized'], 0, 6));
        }

        return array_values(array_slice($breakdown, 0, 6));
    }

    /** @return list<int> */
    private static function parseFigureOrder(mixed $raw): array
    {
        $list = [];
        if (is_array($raw)) {
            $list = $raw;
        } elseif (is_string($raw) && trim($raw) !== '') {
            $decoded = json_decode($raw, true);
            $list = is_array($decoded) ? $decoded : [];
        }
        $out = [];
        foreach ($list as $n) {
            $x = (int) $n;
            if ($x >= 1 && $x <= 6) {
                $out[] = $x;
            }
        }

        return $out;
    }
}
