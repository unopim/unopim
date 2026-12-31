<?php

namespace Webkul\Publication\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Webkul\Publication\Models\PublicationGtin;

/**
 * @extends Factory<PublicationGtin>
 */
class PublicationGtinFactory extends Factory
{
    protected $model = PublicationGtin::class;

    public function definition(): array
    {
        return [
            'publication_id' => PublicationFactory::new(),
            'gtin'           => '04006381333931',
            'recorded_at'    => now(),
        ];
    }
}
