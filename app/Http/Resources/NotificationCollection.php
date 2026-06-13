<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Override;
use Illuminate\Http\Resources\Json\ResourceCollection;

final class NotificationCollection extends ResourceCollection
{
    #[Override]
    public $collects = NotificationResource::class;
}
