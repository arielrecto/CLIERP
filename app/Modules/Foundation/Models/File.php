<?php

namespace App\Modules\Foundation\Models;

use App\Modules\Foundation\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Any uploaded file. It belongs to one record through a polymorphic link, so the same table
 * serves a product's picture, an employee's photo or a contract scan.
 *
 * @property int $id
 * @property int $company_id
 * @property string $attachable_type
 * @property int $attachable_id
 * @property string $collection
 * @property string $disk
 * @property string $path
 * @property string $name
 * @property string|null $mime
 * @property int $size
 * @property int|null $uploaded_by
 */
class File extends Model
{
    use BelongsToCompany;

    public const IMAGE = 'image';

    public const DOCUMENTS = 'documents';

    protected $fillable = ['company_id', 'attachable_type', 'attachable_id', 'collection', 'disk', 'path', 'name', 'mime', 'size', 'uploaded_by'];

    /** @return MorphTo<Model, $this> */
    public function attachable(): MorphTo
    {
        return $this->morphTo();
    }

    public function url(): string
    {
        return "/foundation/files/{$this->id}";
    }
}
