<?php

declare(strict_types=1);

namespace App\Modules\Bakery;

use App\Core\Database;
use App\Core\DateTimeHelper;

final class ProductRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listCategories(bool $onlyActive = false): array
    {
        $where = $onlyActive ? 'WHERE c.is_active = 1' : '';
        $stmt = $this->db->pdo()->query(
            "SELECT c.*,
                    (SELECT COUNT(*) FROM products p WHERE p.category_id = c.id) AS product_count
             FROM product_categories c
             {$where}
             ORDER BY c.is_active DESC, c.name COLLATE NOCASE ASC"
        );
        return $stmt !== false ? $stmt->fetchAll() : [];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findCategoryById(int $id): ?array
    {
        $stmt = $this->db->pdo()->prepare('SELECT * FROM product_categories WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findCategoryByName(string $name, ?int $excludeId = null): ?array
    {
        $sql = 'SELECT * FROM product_categories WHERE lower(name) = lower(:name)';
        $params = [':name' => trim($name)];
        if ($excludeId !== null) {
            $sql .= ' AND id <> :exclude_id';
            $params[':exclude_id'] = $excludeId;
        }
        $sql .= ' LIMIT 1';
        $stmt = $this->db->pdo()->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    public function createCategory(string $name, string $description): int
    {
        $stmt = $this->db->pdo()->prepare(
            'INSERT INTO product_categories (name, description, is_active, created_at)
             VALUES (:name, :description, 1, :created_at)'
        );
        $stmt->execute([
            ':name' => trim($name),
            ':description' => trim($description) !== '' ? trim($description) : null,
            ':created_at' => DateTimeHelper::nowUtc(),
        ]);
        return (int) $this->db->pdo()->lastInsertId();
    }

    public function updateCategory(int $id, string $name, string $description): void
    {
        $stmt = $this->db->pdo()->prepare(
            'UPDATE product_categories SET name = :name, description = :description WHERE id = :id'
        );
        $stmt->execute([
            ':name' => trim($name),
            ':description' => trim($description) !== '' ? trim($description) : null,
            ':id' => $id,
        ]);
    }

    public function setCategoryActive(int $id, bool $isActive): void
    {
        $stmt = $this->db->pdo()->prepare('UPDATE product_categories SET is_active = :active WHERE id = :id');
        $stmt->execute([':active' => $isActive ? 1 : 0, ':id' => $id]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listProducts(string $search = '', string $categoryId = '', string $activeFilter = '1'): array
    {
        $where = [];
        $params = [];

        if ($activeFilter === '1' || $activeFilter === '0') {
            $where[] = 'p.is_active = :active';
            $params[':active'] = (int) $activeFilter;
        }

        if ($categoryId !== '' && ctype_digit($categoryId)) {
            $where[] = 'p.category_id = :cat_id';
            $params[':cat_id'] = (int) $categoryId;
        }

        if ($search !== '') {
            $where[] = '(p.name LIKE :q1 OR p.sku LIKE :q2 OR p.description LIKE :q3)';
            $like = '%' . $search . '%';
            $params[':q1'] = $like;
            $params[':q2'] = $like;
            $params[':q3'] = $like;
        }

        $whereSql = $where !== [] ? ('WHERE ' . implode(' AND ', $where)) : '';

        $stmt = $this->db->pdo()->prepare(
            "SELECT p.*, c.name AS category_name
             FROM products p
             LEFT JOIN product_categories c ON c.id = p.category_id
             {$whereSql}
             ORDER BY p.is_active DESC, p.name COLLATE NOCASE ASC
             LIMIT 300"
        );
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function allActiveProducts(): array
    {
        $stmt = $this->db->pdo()->query(
            'SELECT p.id, p.sku, p.name, p.unit_name, p.selling_price, c.name AS category_name
             FROM products p
             LEFT JOIN product_categories c ON c.id = p.category_id
             WHERE p.is_active = 1
             ORDER BY p.name COLLATE NOCASE ASC'
        );
        return $stmt !== false ? $stmt->fetchAll() : [];
    }

    public function countActiveProducts(): int
    {
        $stmt = $this->db->pdo()->query('SELECT COUNT(*) FROM products WHERE is_active = 1');
        return $stmt !== false ? (int) $stmt->fetchColumn() : 0;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findProductById(int $id): ?array
    {
        $stmt = $this->db->pdo()->prepare('SELECT * FROM products WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findProductBySku(string $sku, ?int $excludeId = null): ?array
    {
        $sql = 'SELECT id, sku FROM products WHERE sku = :sku';
        $params = [':sku' => trim($sku)];
        if ($excludeId !== null) {
            $sql .= ' AND id <> :exclude_id';
            $params[':exclude_id'] = $excludeId;
        }
        $sql .= ' LIMIT 1';
        $stmt = $this->db->pdo()->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function createProduct(array $data): int
    {
        $now = DateTimeHelper::nowUtc();
        $stmt = $this->db->pdo()->prepare(
            'INSERT INTO products (category_id, sku, name, description, unit_name, selling_price, is_active, created_by, created_at, updated_at)
             VALUES (:category_id, :sku, :name, :description, :unit_name, :selling_price, 1, :created_by, :created_at, :updated_at)'
        );
        $stmt->execute([
            ':category_id' => $data['category_id'] ?: null,
            ':sku' => $data['sku'] !== '' ? (string) $data['sku'] : null,
            ':name' => (string) $data['name'],
            ':description' => $data['description'] !== '' ? (string) $data['description'] : null,
            ':unit_name' => (string) $data['unit_name'],
            ':selling_price' => (int) $data['selling_price'],
            ':created_by' => (int) $data['created_by'],
            ':created_at' => $now,
            ':updated_at' => $now,
        ]);
        return (int) $this->db->pdo()->lastInsertId();
    }

    /**
     * Updating catalog product NEVER mutates snapshots in order_items.
     *
     * @param array<string, mixed> $data
     */
    public function updateProduct(int $id, array $data): void
    {
        $stmt = $this->db->pdo()->prepare(
            'UPDATE products
             SET category_id = :category_id,
                 sku = :sku,
                 name = :name,
                 description = :description,
                 unit_name = :unit_name,
                 selling_price = :selling_price,
                 updated_at = :updated_at
             WHERE id = :id'
        );
        $stmt->execute([
            ':category_id' => $data['category_id'] ?: null,
            ':sku' => $data['sku'] !== '' ? (string) $data['sku'] : null,
            ':name' => (string) $data['name'],
            ':description' => $data['description'] !== '' ? (string) $data['description'] : null,
            ':unit_name' => (string) $data['unit_name'],
            ':selling_price' => (int) $data['selling_price'],
            ':updated_at' => DateTimeHelper::nowUtc(),
            ':id' => $id,
        ]);
    }

    public function setProductActive(int $id, bool $isActive): void
    {
        $stmt = $this->db->pdo()->prepare(
            'UPDATE products SET is_active = :active, updated_at = :updated_at WHERE id = :id'
        );
        $stmt->execute([
            ':active' => $isActive ? 1 : 0,
            ':updated_at' => DateTimeHelper::nowUtc(),
            ':id' => $id,
        ]);
    }
}
