<?php

use Webkul\Attribute\Models\AttributeFamilyProxy;
use Webkul\Attribute\Models\AttributeGroupProxy;
use Webkul\Attribute\Models\AttributeProxy;
use Webkul\Category\Models\CategoryFieldProxy;
use Webkul\Category\Models\CategoryProxy;
use Webkul\Core\Models\ChannelProxy;
use Webkul\Core\Models\CurrencyProxy;
use Webkul\Core\Models\LocaleProxy;
use Webkul\DataTransfer\Models\JobInstancesProxy;
use Webkul\MagicAI\Models\MagicAISystemPromptProxy;
use Webkul\MagicAI\Models\MagicPromptProxy;
use Webkul\Measurement\Models\MeasurementFamilyProxy;
use Webkul\Product\Models\AssociationTypeProxy;
use Webkul\ProductPassport\Models\PassportTemplateProxy;
use Webkul\User\Models\AdminProxy;
use Webkul\User\Models\RoleProxy;
use Webkul\Webhook\Models\Webhook;

return [
    'baseline_models' => [
        AttributeGroupProxy::class,
        AttributeProxy::class,
        AttributeFamilyProxy::class,
        CategoryProxy::class,
        CategoryFieldProxy::class,
        ChannelProxy::class,
        CurrencyProxy::class,
        LocaleProxy::class,
        MeasurementFamilyProxy::class,
        RoleProxy::class,
        AdminProxy::class,
        MagicPromptProxy::class,
        MagicAISystemPromptProxy::class,
        AssociationTypeProxy::class,
        JobInstancesProxy::class,
        PassportTemplateProxy::class,
        Webhook::class,
    ],
];
