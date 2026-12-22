<?php

namespace App\Modules\Tax\Models;

use App\Modules\Foundation\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A BIR form the company has to file for a period, and how far along it is. Due dates are typed in by the
 * accountant, because they depend on the taxpayer's filing calendar and must be confirmed with the BIR.
 *
 * @property int $id
 * @property int $company_id
 * @property string $form
 * @property Carbon $period_start
 * @property Carbon $period_end
 * @property Carbon|null $due_date
 * @property string $status
 * @property numeric-string|null $amount
 * @property string|null $reference
 * @property Carbon|null $filed_on
 * @property string|null $notes
 */
class TaxFiling extends Model
{
    use BelongsToCompany;

    public const FORMS = ['0619-E', '1601-C', '1601-EQ', '1604-C', '1604-E', '1702', '2307', '2316', '2550Q', '2551Q'];

    public const STATUSES = ['draft', 'prepared', 'reviewed', 'filed', 'paid', 'amended'];

    /** Each status can move one step on; a filed or paid return can be amended, and an amended one goes back to prepared. */
    public const NEXT = [
        'draft' => ['prepared'], 'prepared' => ['reviewed', 'draft'], 'reviewed' => ['filed', 'prepared'],
        'filed' => ['paid', 'amended'], 'paid' => ['amended'], 'amended' => ['prepared'],
    ];

    protected $fillable = ['company_id', 'form', 'period_start', 'period_end', 'due_date', 'status', 'amount', 'reference', 'filed_on', 'notes', 'created_by'];

    protected function casts(): array
    {
        return ['period_start' => 'date', 'period_end' => 'date', 'due_date' => 'date', 'filed_on' => 'date', 'amount' => 'decimal:2'];
    }
}
