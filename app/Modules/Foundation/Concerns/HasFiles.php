<?php

namespace App\Modules\Foundation\Concerns;

use App\Modules\Foundation\Models\File;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;

/** For a model that can own files. Its module must also register it with Attachables. */
trait HasFiles
{
    /** @return MorphMany<File, $this> */
    public function files(): MorphMany
    {
        return $this->morphMany(File::class, 'attachable')->orderBy('id');
    }

    /**
     * The current picture (the newest file in the image collection).
     *
     * @return MorphOne<File, $this>
     */
    public function image(): MorphOne
    {
        return $this->morphOne(File::class, 'attachable')->where('collection', File::IMAGE)->latestOfMany();
    }

    /** @return array{id: int, url: string}|null */
    public function imageData(): ?array
    {
        $image = $this->image;

        return $image ? ['id' => $image->id, 'url' => $image->url()] : null;
    }
}
