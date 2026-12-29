<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;

/**
 * Sorting for list tables whose headers carry data-sort="..." (see public/js/table-sort.js).
 *
 * A key is either a column of the list's own table ("plate_number") or a column of a
 * linked table ("vehicle:plate_number"). Every key is checked against the real database
 * columns, so nothing from the address bar reaches SQL unchecked.
 */
class HeaderSort
{
    /** relation prefix => [foreign key on the list table, linked table] */
    public const RELATIONS = [
        'vehicle' => ['vehicle_id', 'vehicles'],
        'employee' => ['employee_id', 'employees'],
        'branch' => ['branch_location_id', 'branch_locations'],
        'executive' => ['executive_agent_id', 'executive_agents'],
        'sales_agent' => ['sales_agent_id', 'sales_agents'],
        'payment_method' => ['payment_method_id', 'payment_methods'],
        'expense_transaction' => ['expense_transaction_id', 'expense_transactions'],
    ];

    private static array $columns = [];

    public static function columns(string $table): array
    {
        return self::$columns[$table] ??= Schema::getColumnListing($table);
    }

    public static function direction(string $param = 'sort'): string
    {
        return strtolower((string) request()->query(self::dirParam($param))) === 'desc' ? 'desc' : 'asc';
    }

    public static function dirParam(string $param): string
    {
        return $param === 'sort' ? 'dir' : $param.'_dir';
    }

    /** Apply ?sort=&dir= (or a named pair) to an Eloquent query. Unknown keys are ignored. */
    public static function apply(Builder $query, string $param = 'sort'): Builder
    {
        $key = trim((string) request()->query($param, ''));
        if ($key === '' || ! preg_match('/^[a-z0-9_]+(:[a-z0-9_]+)?$/', $key)) {
            return $query;
        }

        $model = $query->getModel();
        $table = $model->getTable();
        $dir = self::direction($param);

        if (str_contains($key, ':')) {
            [$rel, $col] = explode(':', $key, 2);
            if (! isset(self::RELATIONS[$rel])) {
                return $query;
            }
            [$fk, $relTable] = self::RELATIONS[$rel];
            if (! in_array($fk, self::columns($table), true) || ! in_array($col, self::columns($relTable), true)) {
                return $query;
            }
            $sub = \DB::table($relTable)->select($relTable.'.'.$col)
                ->whereColumn($relTable.'.id', $table.'.'.$fk)->limit(1);
            $query->reorder()->orderByRaw('('.$sub->toSql().') IS NULL')
                ->orderBy($sub, $dir);
        } else {
            if (! in_array($key, self::columns($table), true)) {
                return $query;
            }
            $query->reorder()->orderByRaw($query->getQuery()->getGrammar()->wrap($table.'.'.$key).' IS NULL')
                ->orderBy($table.'.'.$key, $dir);
        }

        return $query->orderBy($table.'.'.$model->getKeyName(), 'desc');
    }
}
