<?php

namespace App\GenUI\Schema;

/**
 * A string that names a column of bound data. Structurally just a string; the
 * definition validator finds these nodes by type and checks the name against
 * the bound dataset's real columns before anything is rendered.
 */
class ColumnNode extends StringNode
{
    public function __construct()
    {
        $this->max(64)->pattern('/^[A-Za-z_][A-Za-z0-9_]{0,63}$/');
    }
}
