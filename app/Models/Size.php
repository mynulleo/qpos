<?php

/**
 * @Quill Information Technology
 */

namespace App\Models;

use App\Models\Base\BaseModel;

class Size extends BaseModel
{
    protected $guarded = ['id'];

    protected $appends = ['sorting'];

    protected $logName = "Size";

    public function getSortingAttribute()
    {
        return isset($this->attributes['sort']) ? (int) $this->attributes['sort'] : 0;
    }

    public function setSortingAttribute($value)
    {
        $this->attributes['sort'] = ($value !== null && $value !== '') ? (int) $value : 0;
    }

    // file image push

    // date format
}
