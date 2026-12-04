<?php

declare(strict_types=1);

/**
 * Searches, filters, sorts, and paginates the active storefront catalog using safe parameterized queries.
 *
 * @param mysqli $conn
 * @param array{
 *     search?: ?string,
 *     section?: ?string,
 *     min_price?: int|float|string|null,
 *     max_price?: int|float|string|null,
 *     sort?: ?string,
 *     page?: int|string|null,
 *     per_page?: int|string|null,
 *     location?: ?string
 * } $criteria
 * @return array{
 *     items: array<int, array<string, mixed>>,
 *     total_items: int,
 *     current_page: int,
 *     per_page: int,
 *     total_pages: int,
 *     has_next: bool,
 *     has_prev: bool,
 *     applied_filters: array{
 *         search: string,
 *         section: string,
 *         min_price: ?float,
 *         max_price: ?float,
 *         sort: string,
 *         page: int,
 *         per_page: int
 *     }
 * }
 */
function catalogSearchProducts(mysqli $conn, array $criteria = []): array
{
    $location = (string) ($criteria['location'] ?? 'home');
    $allowedLocations = ['home', 'shopping', 'both'];
    if (!in_array($location, $allowedLocations, true)) {
        $location = 'home';
    }

    $conditions = ['is_active = 1'];
    $params = [];
    $types = '';

    if ($location === 'home') {
        $conditions[] = "display_location IN ('home', 'both')";
    } elseif ($location === 'shopping') {
        $conditions[] = "display_location IN ('shopping', 'both')";
    }

    // 1. Parameterized Search
    $search = trim((string) ($criteria['search'] ?? ($criteria['q'] ?? '')));
    if ($search !== '') {
        $conditions[] = '(name LIKE ? OR home_section LIKE ?)';
        $searchTerm = '%' . $search . '%';
        $params[] = $searchTerm;
        $params[] = $searchTerm;
        $types .= 'ss';
    }

    // 2. Section Filter ('product' vs 'product_2')
    $section = trim((string) ($criteria['section'] ?? 'all'));
    if ($section === 'product' || $section === 'product_2') {
        $conditions[] = 'home_section = ?';
        $params[] = $section;
        $types .= 's';
    } else {
        $section = 'all';
    }

    // 3. Price Range Filters
    $minPrice = null;
    if (isset($criteria['min_price']) && $criteria['min_price'] !== '' && is_numeric($criteria['min_price'])) {
        $minPrice = max(0.0, (float) $criteria['min_price']);
        $conditions[] = 'price >= ?';
        $params[] = $minPrice;
        $types .= 'd';
    }

    $maxPrice = null;
    if (isset($criteria['max_price']) && $criteria['max_price'] !== '' && is_numeric($criteria['max_price'])) {
        $maxPrice = max(0.0, (float) $criteria['max_price']);
        if ($minPrice !== null && $maxPrice < $minPrice) {
            // If min > max, swap or ensure valid range
            $temp = $minPrice;
            $minPrice = $maxPrice;
            $maxPrice = $temp;
        }
        $conditions[] = 'price <= ?';
        $params[] = $maxPrice;
        $types .= 'd';
    }

    // 4. Safe Server-Side Sorting (Allowlisted)
    $sortRaw = (string) ($criteria['sort'] ?? 'featured');
    $normalizedSort = match ($sortRaw) {
        'price_asc', 'price-low' => 'price_asc',
        'price_desc', 'price-high' => 'price_desc',
        'name_asc', 'name' => 'name_asc',
        default => 'featured',
    };

    $orderBy = match ($normalizedSort) {
        'price_asc' => 'price ASC, id ASC',
        'price_desc' => 'price DESC, id ASC',
        'name_asc' => 'name ASC, id ASC',
        'featured' => 'home_section ASC, id DESC',
    };

    $whereClause = implode(' AND ', $conditions);

    // 5. Total Count Query for Pagination
    $countSql = "SELECT COUNT(*) FROM products WHERE {$whereClause}";
    $countStmt = $conn->prepare($countSql);
    if (!$countStmt) {
        throw new RuntimeException('Failed to prepare count query: ' . $conn->error);
    }
    if ($types !== '') {
        $countStmt->bind_param($types, ...$params);
    }
    $countStmt->execute();
    $totalItems = (int) ($countStmt->get_result()->fetch_row()[0] ?? 0);
    $countStmt->close();

    // 6. Pagination Parameters
    $rawPerPage = filter_var($criteria['per_page'] ?? 6, FILTER_VALIDATE_INT);
    $perPage = ($rawPerPage !== false && $rawPerPage > 0 && $rawPerPage <= 48) ? (int) $rawPerPage : 6;
    $totalPages = max(1, (int) ceil($totalItems / $perPage));

    $rawPage = filter_var($criteria['page'] ?? 1, FILTER_VALIDATE_INT);
    $currentPage = ($rawPage !== false && $rawPage > 0) ? (int) $rawPage : 1;
    if ($currentPage > $totalPages && $totalItems > 0) {
        $currentPage = $totalPages;
    }

    $offset = ($currentPage - 1) * $perPage;

    // 7. Paginated Items Query
    $dataSql = "SELECT id, legacy_table, legacy_id, home_section, display_location, product_img, name, price, real_price
                FROM products
                WHERE {$whereClause}
                ORDER BY {$orderBy}
                LIMIT ? OFFSET ?";
    $dataStmt = $conn->prepare($dataSql);
    if (!$dataStmt) {
        throw new RuntimeException('Failed to prepare data query: ' . $conn->error);
    }

    $dataTypes = $types . 'ii';
    $dataParams = array_merge($params, [$perPage, $offset]);
    $dataStmt->bind_param($dataTypes, ...$dataParams);
    $dataStmt->execute();
    $result = $dataStmt->get_result();

    $items = [];
    while ($row = $result->fetch_assoc()) {
        $items[] = $row;
    }
    $dataStmt->close();

    return [
        'items' => $items,
        'total_items' => $totalItems,
        'current_page' => $currentPage,
        'per_page' => $perPage,
        'total_pages' => $totalPages,
        'has_next' => $currentPage < $totalPages,
        'has_prev' => $currentPage > 1,
        'applied_filters' => [
            'search' => $search,
            'section' => $section,
            'min_price' => $minPrice,
            'max_price' => $maxPrice,
            'sort' => $normalizedSort,
            'page' => $currentPage,
            'per_page' => $perPage,
        ],
    ];
}
