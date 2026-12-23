<?php

namespace App\Services;

use App\Models\Material;
use App\Models\MaterialMovement;
use App\Models\Order;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Services\Concerns\CleansInput;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Raw-material stock (fabric, trims, accessories, packaging).
 *
 * - Quantities are whole thousandths (1.250 kg = 1250), entered with up to 3 decimals, at most 999,999.999.
 * - Every change is a movement row; materials.on_hand_milli is kept equal to their sum, and is changed only
 *   after the material row is locked as the FIRST read of the transaction (MySQL REPEATABLE READ).
 * - Stock can never go below zero. Movements are append-only; a mistake is fixed with an adjustment that has a reason.
 * - Stock is separate from finished goods (InventoryService) and from purchase orders: receiving a PO does not add stock.
 *
 * Callers must authorize first; this class contains no permission checks.
 */
class MaterialService
{
    use CleansInput;

    public const MAX_MILLI = 999_999_999;

    public function __construct(private readonly AuditLogger $audit)
    {
    }

    /** @param  array<string, mixed>  $data  code, name, category, unit, reorder_level? @throws ValidationException */
    public function create(array $data, User $actor): Material
    {
        $clean = $this->validateMaster($data, null);

        try {
            $material = new Material($clean);
            $material->forceFill(['on_hand_milli' => 0, 'is_active' => true])->save();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['code' => 'This code is already used.']);
        }

        $this->audit->log('material.created', $material, ['code' => $material->code], $actor);

        return $material;
    }

    /** The unit and category cannot change once there is stock history, so old movements keep their meaning. */
    public function update(Material $material, array $data, User $actor): Material
    {
        return DB::transaction(function () use ($material, $data, $actor) {
            $locked = Material::query()->whereKey($material->id)->lockForUpdate()->firstOrFail();
            $clean = $this->validateMaster($data, $locked);

            if (MaterialMovement::query()->where('material_id', $locked->id)->exists()
                && ($clean['unit'] !== $locked->unit || $clean['category'] !== $locked->category)) {
                throw ValidationException::withMessages(['unit' => 'The unit and category cannot change once stock has been recorded.']);
            }

            try {
                $locked->fill($clean)->save();
            } catch (UniqueConstraintViolationException) {
                throw ValidationException::withMessages(['code' => 'This code is already used.']);
            }

            $this->audit->log('material.updated', $locked, ['code' => $locked->code], $actor);

            return $locked;
        });
    }

    public function setActive(Material $material, bool $active, User $actor): Material
    {
        $material->forceFill(['is_active' => $active])->save();
        $this->audit->log($active ? 'material.activated' : 'material.deactivated', $material, ['code' => $material->code], $actor);

        return $material;
    }

    /** @param  array<string, mixed>  $data  quantity, moved_on?, purchase_order_id?, note? */
    public function receive(Material $material, array $data, User $actor): MaterialMovement
    {
        return $this->move($material, MaterialMovement::TYPE_RECEIPT, 1, $data, $actor);
    }

    /** @param  array<string, mixed>  $data  quantity, moved_on?, order_id?, note? */
    public function issue(Material $material, array $data, User $actor): MaterialMovement
    {
        return $this->move($material, MaterialMovement::TYPE_ISSUE, -1, $data, $actor);
    }

    /** @param  array<string, mixed>  $data  direction (add|remove), quantity, moved_on?, note (required) */
    public function adjust(Material $material, array $data, User $actor): MaterialMovement
    {
        $direction = (string) ($data['direction'] ?? '');

        if (! in_array($direction, ['add', 'remove'], true)) {
            throw ValidationException::withMessages(['direction' => 'Choose whether to add or remove stock.']);
        }

        if ($this->text($data['note'] ?? null, 255) === null) {
            throw ValidationException::withMessages(['note' => 'Give the reason for the adjustment.']);
        }

        return $this->move($material, MaterialMovement::TYPE_ADJUSTMENT, $direction === 'add' ? 1 : -1, $data, $actor);
    }

    /** "12.5" -> 12500. Returns null and records an error for anything else. @param  array<string, string>  $errors */
    public function parseQuantity(mixed $value, string $field, array &$errors, string $label = 'quantity'): ?int
    {
        $raw = trim((string) ($value ?? ''));

        if (preg_match('/^(\d{1,6})(?:\.(\d{1,3}))?$/', $raw, $m) === 1) {
            $milli = (int) $m[1] * 1000 + (int) str_pad($m[2] ?? '', 3, '0');

            if ($milli >= 1 && $milli <= self::MAX_MILLI) {
                return $milli;
            }
        }

        $errors[$field] = "Enter a {$label} above zero, up to 999,999.999 with at most 3 decimals.";

        return null;
    }

    /** True when the stored on-hand figure equals the sum of the movements. Used by tests and the doctor check. */
    public function isConsistent(Material $material): bool
    {
        return (int) MaterialMovement::query()->where('material_id', $material->id)->sum('quantity_milli')
            === (int) Material::query()->whereKey($material->id)->value('on_hand_milli');
    }

    private function move(Material $material, string $type, int $sign, array $data, User $actor): MaterialMovement
    {
        $errors = [];
        $milli = $this->parseQuantity($data['quantity'] ?? null, 'quantity', $errors);

        $date = $this->parseDate($data['moved_on'] ?? today()->toDateString(), 'moved_on', $errors);
        if ($date === null && ! isset($errors['moved_on'])) {
            $date = today();
        } elseif ($date !== null && $date->gt(today())) {
            $errors['moved_on'] = 'The date cannot be in the future.';
        }

        $poId = null;
        if (! empty($data['purchase_order_id'])) {
            $poId = (int) $data['purchase_order_id'];
            $po = PurchaseOrder::query()->find($poId);
            if ($type !== MaterialMovement::TYPE_RECEIPT) {
                $errors['purchase_order_id'] = 'A purchase order can be referenced on a receipt only.';
            } elseif ($po === null || $po->isCancelled() || $po->isDraft()) {
                $errors['purchase_order_id'] = 'Choose a placed purchase order.';
            }
        }

        $orderId = null;
        if (! empty($data['order_id'])) {
            $orderId = (int) $data['order_id'];
            $order = Order::query()->find($orderId);
            if ($type !== MaterialMovement::TYPE_ISSUE) {
                $errors['order_id'] = 'An order can be referenced on an issue only.';
            } elseif ($order === null || $order->isCancelled()) {
                $errors['order_id'] = 'Choose an order that is not cancelled.';
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return DB::transaction(function () use ($material, $type, $sign, $milli, $date, $poId, $orderId, $data, $actor) {
            // First read of the transaction: the lock fixes the row we judge and then change.
            $locked = Material::query()->whereKey($material->id)->lockForUpdate()->firstOrFail();

            if (! $locked->is_active) {
                throw ValidationException::withMessages(['material' => 'This material is inactive.']);
            }

            $delta = $sign * $milli;
            $after = $locked->on_hand_milli + $delta;

            if ($after < 0) {
                throw ValidationException::withMessages(['quantity' => 'Only '.Material::format($locked->on_hand_milli).' '.$locked->unit.' in stock.']);
            }

            if ($after > self::MAX_MILLI * 10) {
                throw ValidationException::withMessages(['quantity' => 'The stock figure would become unrealistically large.']);
            }

            $movement = new MaterialMovement([
                'type' => $type, 'quantity_milli' => $delta, 'moved_on' => $date->toDateString(), 'note' => $this->text($data['note'] ?? null, 255),
            ]);
            $movement->forceFill(['material_id' => $locked->id, 'purchase_order_id' => $poId, 'order_id' => $orderId, 'created_by' => $actor->id])->save();

            $locked->forceFill(['on_hand_milli' => $after])->save();

            $this->audit->log('material.'.$type, $locked, [
                'code' => $locked->code, 'quantity' => Material::plain($milli), 'unit' => $locked->unit, 'on_hand_after' => Material::plain($after),
                'purchase_order_id' => $poId, 'order_id' => $orderId,
            ], $actor);

            return $movement;
        });
    }

    /** @return array{code: string, name: string, category: string, unit: string, reorder_level_milli: int} */
    private function validateMaster(array $data, ?Material $existing): array
    {
        $errors = [];
        $code = strtoupper((string) $this->text($data['code'] ?? null, 30));
        if (preg_match('/^[A-Z0-9][A-Z0-9._-]{1,29}$/', $code) !== 1) {
            $errors['code'] = 'Code: 2-30 letters, digits, dot, dash or underscore.';
        } elseif (Material::query()->where('code', $code)->when($existing, fn ($q) => $q->whereKeyNot($existing->id))->exists()) {
            $errors['code'] = 'This code is already used.';
        }

        $name = $this->text($data['name'] ?? null, 120);
        $name === null && $errors['name'] = 'Enter the material name.';

        $category = (string) ($data['category'] ?? '');
        array_key_exists($category, Material::CATEGORIES) || $errors['category'] = 'Choose a category.';

        $unit = (string) ($data['unit'] ?? '');
        array_key_exists($unit, Material::UNITS) || $errors['unit'] = 'Choose a unit.';

        $reorder = 0;
        if (trim((string) ($data['reorder_level'] ?? '')) !== '') {
            $reorder = $this->parseQuantity($data['reorder_level'], 'reorder_level', $errors, 'reorder level') ?? 0;
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return ['code' => $code, 'name' => $name, 'category' => $category, 'unit' => $unit, 'reorder_level_milli' => $reorder];
    }
}
