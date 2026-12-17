<?php
declare(strict_types=1);

function maxone_restaurant_normalize_menu_variants(array $labels, array $prices): array
{
    if ($labels === [] || array_keys($labels) !== array_keys($prices)) {
        throw new InvalidArgumentException('Tambahkan minimal satu varian dengan nama dan harga.');
    }

    $variants = [];
    $seenLabels = [];
    foreach ($labels as $index => $rawLabel) {
        if (!is_string($rawLabel) && !is_int($rawLabel)) {
            throw new InvalidArgumentException('Nama varian tidak valid.');
        }
        if (!is_string($prices[$index]) && !is_int($prices[$index])) {
            throw new InvalidArgumentException('Harga varian tidak valid.');
        }
        $label = trim((string)$rawLabel);
        $price = filter_var((string)$prices[$index], FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => 2147483647],
        ]);
        $normalizedLabel = mb_strtolower($label);
        if ($label === '' || mb_strlen($label) > 50 || preg_match('/[\x00-\x1F\x7F]/', $label)
            || $price === false || isset($seenLabels[$normalizedLabel])) {
            throw new InvalidArgumentException('Setiap varian harus memiliki nama unik dan harga yang valid.');
        }
        $seenLabels[$normalizedLabel] = true;
        $variants[] = [
            'label' => $label,
            'price' => (int)$price,
            'sort_order' => count($variants),
        ];
    }

    return $variants;
}

function maxone_restaurant_validate_menu_subgroup(PDO $pdo, int $subgroupId, string $category): void
{
    if ($subgroupId < 1 || !in_array($category, ['food', 'beverage'], true)) {
        throw new InvalidArgumentException('Pilih subgroup menu yang valid.');
    }
    $query = $pdo->prepare('SELECT category FROM restaurant_menu_subgroups WHERE id=?');
    $query->execute([$subgroupId]);
    $subgroupCategory = $query->fetchColumn();
    if (!is_string($subgroupCategory) || $subgroupCategory !== $category) {
        throw new InvalidArgumentException('Subgroup harus sesuai dengan kategori makanan atau minuman.');
    }
}
