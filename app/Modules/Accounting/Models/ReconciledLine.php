<?php

namespace App\Modules\Accounting\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $bank_reconciliation_id
 * @property int $journal_line_id
 */
class ReconciledLine extends Model
{
    protected $fillable = ['bank_reconciliation_id', 'journal_line_id'];
}
