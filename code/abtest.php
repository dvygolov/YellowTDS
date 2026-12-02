<?php
require_once __DIR__ . '/cookies.php';
require_once __DIR__ . '/logging.php';
require_once __DIR__ . '/campaign.php';

class AbTest
{
    private Campaign $campaign;
    public function __construct(Campaign $campaign)
    {
        $this->campaign = $campaign;
    }

    public function select_item(array $items, string $item_type, bool $is_folder): array
    {
        return $this->select_distributed($items, $item_type, $is_folder, 'equal', []);
    }

    private function get_saved_item(string $item_type, array $items, bool $is_folder): string
    {
        $item = get_cookie($item_type);

        if (!in_array($item, $items, true) || ($is_folder && !$this->is_folder_valid($item))) {
            return '';
        }

        return $item;
    }

    private function is_folder_valid(string $item): bool
    {
        return is_dir(__DIR__ . '/' . $item);
    }

    private function get_random_item(array $items): string
    {
        $random_index = rand(0, count($items) - 1);
        $item = $items[$random_index];
        return $item;
    }

    private function get_weighted_item(array $items, array $weights): string
    {
        $total = array_sum($weights);
        if ($total <= 0) {
            return $this->get_random_item($items);
        }
        $rand = mt_rand(1, (int)$total);
        $cumulative = 0;
        for ($i = 0; $i < count($items); $i++) {
            $cumulative += $weights[$i] ?? 0;
            if ($rand <= $cumulative) {
                return $items[$i];
            }
        }
        return $items[count($items) - 1];
    }

    public function select_distributed(array $items, string $item_type, bool $is_folder, string $distribution, array $weights): array
    {
        if (empty($items))
            add_error_log("No items found for $item_type in campaign {$this->campaign->campaignId}!", false, true);

        $item = '';

        if ($this->campaign->saveUserFlow && !str_starts_with($item_type, 'step_')) {
            $item = $this->get_saved_item($item_type, $items, $is_folder);
        }

        if ($item === '') {
            $item = ($distribution === 'weighted' && !empty($weights))
                ? $this->get_weighted_item($items, $weights)
                : $this->get_random_item($items);
        }

        return [$item, array_search($item, $items)];
    }

    /**
     * Pick one item by equal/weighted distribution without sticky cookies.
     * Sticky path assignment is handled by experiments.php.
     */
    public function select_distribution(array $items, string $distribution, array $weights): string
    {
        if ($items === []) {
            return '';
        }
        return ($distribution === 'weighted' && !empty($weights))
            ? $this->get_weighted_item($items, $weights)
            : $this->get_random_item($items);
    }

    /**
     * Thompson Sampling: each arm is a whole funnel (path).
     * @param string[] $pathNames
     */
    public function select_thompson_path(array $pathNames, string $flowName, string $status): string
    {
        if ($pathNames === []) {
            return '';
        }

        global $db;
        $stats = $db->get_path_stats($this->campaign->campaignId, $flowName, $status);

        $statsMap = [];
        foreach ($stats as $row) {
            $statsMap[$row['path']] = ['imp' => (int)$row['impressions'], 'conv' => (int)$row['conversions']];
        }

        $bestScore = -1;
        $bestPath = $pathNames[0];

        foreach ($pathNames as $name) {
            $imp = $statsMap[$name]['imp'] ?? 0;
            $conv = $statsMap[$name]['conv'] ?? 0;
            $score = self::random_beta($conv + 1, $imp - $conv + 1);
            if ($score > $bestScore) {
                $bestScore = $score;
                $bestPath = $name;
            }
        }

        return $bestPath;
    }

    /**
     * Build the per-path stats map used for the win-probability display.
     * Every supplied path is present, even when it has zero collected stats,
     * so a path without clicks is not silently dropped from the UI.
     * Stats rows for paths that are not in the supplied list are ignored.
     * @param PathSettings[] $paths paths to include in the map
     * @param array $statsRows rows returned by Db::get_path_stats()
     * @return array ['pathName' => ['imp' => N, 'conv' => N], ...]
     */
    public static function build_path_stats_map(array $paths, array $statsRows): array
    {
        $map = [];
        foreach ($paths as $path) {
            if (!($path instanceof PathSettings)) {
                continue;
            }
            $map[$path->name] = ['imp' => 0, 'conv' => 0];
        }
        foreach ($statsRows as $row) {
            $name = $row['path'] ?? '';
            if ($name === '' || !array_key_exists($name, $map)) {
                continue;
            }
            $map[$name] = ['imp' => (int)$row['impressions'], 'conv' => (int)$row['conversions']];
        }
        return $map;
    }

    /**
     * Compute win probability for each variant via Monte Carlo simulation.
     * @param array $statsMap ['variantName' => ['imp' => N, 'conv' => N], ...]
     * @param int $numSamples number of simulations
     * @return array ['variantName' => probabilityPercent, ...] sorted desc
     */
    public static function compute_win_probabilities(array $statsMap, int $numSamples = 5000): array
    {
        if (count($statsMap) < 2) return [];

        $winCount = array_fill_keys(array_keys($statsMap), 0);

        for ($i = 0; $i < $numSamples; $i++) {
            $bestScore = -1.0;
            $bestKey = null;
            foreach ($statsMap as $key => $s) {
                $imp = $s['imp'] ?? 0;
                $conv = $s['conv'] ?? 0;
                $score = self::random_beta($conv + 1, $imp - $conv + 1);
                if ($score > $bestScore) {
                    $bestScore = $score;
                    $bestKey = $key;
                }
            }
            if ($bestKey !== null) {
                $winCount[$bestKey]++;
            }
        }

        $total = array_sum($winCount);
        if ($total <= 0) return [];

        // Largest remainder method: floor each percentage, then distribute the
        // leftover points so the displayed probabilities always sum to 100.
        $result = [];
        $fractions = [];
        $sum = 0;
        foreach ($winCount as $key => $wins) {
            $exact = $wins / $total * 100;
            $floor = (int) floor($exact);
            $result[$key] = $floor;
            $fractions[$key] = $exact - $floor;
            $sum += $floor;
        }
        arsort($fractions);
        $remaining = 100 - $sum;
        foreach (array_slice(array_keys($fractions), 0, $remaining) as $key) {
            $result[$key]++;
        }

        arsort($result);
        return $result;
    }

    // ── Beta distribution sampling (Marsaglia & Tsang) ──

    public static function random_beta(float $alpha, float $beta): float
    {
        $a = self::gamma_sample($alpha);
        $b = self::gamma_sample($beta);
        return $a / ($a + $b);
    }

    private static function gamma_sample(float $shape): float
    {
        if ($shape < 1.0) {
            $shape += 1.0;
            $u = mt_rand() / mt_getrandmax();
            return self::gamma_sample($shape) * pow($u, 1.0 / ($shape - 1));
        }

        $d = $shape - 1.0 / 3.0;
        $c = 1.0 / sqrt(9.0 * $d);

        while (true) {
            do {
                $x = self::gaussian();
                $v = 1.0 + $c * $x;
            } while ($v <= 0);

            $v = $v * $v * $v;
            $u = mt_rand() / mt_getrandmax();

            if ($u < 1.0 - 0.0331 * ($x * $x) * ($x * $x)) {
                return $d * $v;
            }

            if (log($u) < 0.5 * $x * $x + $d * (1 - $v + log($v))) {
                return $d * $v;
            }
        }
    }

    private static function gaussian(): float
    {
        static $z1 = null, $hasSpare = false;

        if ($hasSpare) {
            $hasSpare = false;
            return $z1;
        }

        $hasSpare = true;

        $u1 = mt_rand() / mt_getrandmax();
        $u2 = mt_rand() / mt_getrandmax();

        $r = sqrt(-2.0 * log($u1));
        $theta = 2.0 * M_PI * $u2;

        $z0 = $r * cos($theta);
        $z1 = $r * sin($theta);

        return $z0;
    }

}
