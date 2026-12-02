<?php

namespace App\Domain\Repositories;

interface EquipmentRepositoryInterface
{
    public function findUserByUsername(string $username): ?array;
    public function findUser(int $id): ?array;
    public function equipment(array $filters = []): array;
    public function equipmentPage(array $filters, int $page, int $perPage = 20): array;
    public function findEquipment(int $id): ?array;
    public function lockEquipment(int $id): ?array;
    public function equipmentOptions(): array;
    public function categories(bool $activeOnly = false): array;
    public function locations(bool $activeOnly = false): array;
    public function availableQuantity(int $equipmentId, ?int $excludeRequestId = null): int;
    public function borrowRequests(string $role, int $userId, ?string $status = null): array;
    public function borrowRequestsPage(string $role, int $userId, array $filters, int $page, int $perPage = 20): array;
    public function borrowingsPage(string $role, int $userId, array $filters, int $page, int $perPage = 20): array;
    public function userUnreturnedCounts(): array;
    public function userBorrowedItems(int $userId): array;
    public function userOpenRequests(int $userId): array;
    public function findBorrowRequest(int $id): ?array;
    public function borrowRequestItems(int $requestId): array;
    public function notifications(int $userId, int $limit = 50): array;
    public function notificationsPage(int $userId, array $filters, int $page, int $perPage = 25): array;
    public function auditLogsPage(array $filters, int $page, int $perPage = 25): array;
    public function dashboard(string $role, int $userId): array;
}
