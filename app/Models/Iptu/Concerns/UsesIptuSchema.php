<?php

namespace App\Models\Iptu\Concerns;

trait UsesIptuSchema
{
    public function getTable(): string
    {
        $table = parent::getTable();

        if ($this->getConnection()->getDriverName() === 'pgsql' && ! str_contains($table, '.')) {
            return 'iptu.'.$table;
        }

        return $table;
    }
}
