<?php

use Webkul\Product\ListingViews\GroupedListingView;
use Webkul\Product\ListingViews\IndividualListingView;

return [
    'top_level' => GroupedListingView::class,
    'sellable'  => IndividualListingView::class,
];
