<?php

use Webkul\Admin\Sso\OidcSettings;
use Webkul\Admin\Sso\OidcSettingsValidator;
use Webkul\Core\Platform\ModuleGate;
use Webkul\Core\Rules\HideableSections;
use Webkul\Core\Rules\IpPatternRule;
use Webkul\Core\Rules\PlatformModuleSelection;
use Webkul\MagicAI\MagicAI;

return [
    /**
     * General.
     */
    [
        'key'  => 'general',
        'name' => 'admin::app.configuration.index.general.title',
        'info' => 'admin::app.configuration.index.general.info',
        'sort' => 1,
    ], [
        'key'       => 'general.magic_ai',
        'name'      => 'admin::app.configuration.index.general.magic-ai.title',
        'info'      => 'admin::app.configuration.index.general.magic-ai.info',
        'icon'      => 'settings/magic-ai.svg',
        'acl'       => 'ai-agent.general',
        'sort'      => 3,
    ], [
        'key'    => 'general.magic_ai.settings',
        'name'   => 'admin::app.configuration.index.general.magic-ai.settings.title',
        'info'   => 'admin::app.configuration.index.general.magic-ai.settings.title-info',
        'sort'   => 2,
        'fields' => [
            [
                'name'  => 'enabled',
                'title' => 'admin::app.configuration.index.general.magic-ai.settings.enabled',
                'type'  => 'boolean',
            ], [
                'name'  => 'ai_platform',
                'title' => 'admin::app.configuration.index.general.magic-ai.settings.ai-platform',
                'type'  => 'blade',
                'path'  => 'admin::configuration.magic-ai.field.text-generation-platform',
            ], [
                'name'  => 'ai_model',
                'title' => 'admin::app.configuration.index.general.magic-ai.settings.ai-model',
                'type'  => 'blade',
                'path'  => 'admin::configuration.magic-ai.field.text-generation-model',
            ], [
                'name'          => 'max_tokens',
                'title'         => 'admin::app.configuration.index.general.magic-ai.settings.max-tokens',
                'type'          => 'number',
                'info'          => 'admin::app.configuration.index.general.magic-ai.settings.max-tokens-info',
                'default_value' => (string) MagicAI::DEFAULT_MAX_TOKENS,
                'validation'    => ['nullable', 'integer', 'min:1', 'max:'.MagicAI::MAX_TOKENS_CEILING],
            ],
        ],
    ], [
        'key'    => 'general.magic_ai.image_generation',
        'name'   => 'admin::app.configuration.index.general.magic-ai.image-generation.title',
        'info'   => 'admin::app.configuration.index.general.magic-ai.image-generation.title-info',
        'sort'   => 3,
        'fields' => [
            [
                'name'  => 'enabled',
                'title' => 'admin::app.configuration.index.general.magic-ai.image-generation.enabled',
                'type'  => 'boolean',
            ], [
                'name'  => 'ai_platform',
                'title' => 'admin::app.configuration.index.general.magic-ai.image-generation.ai-platform',
                'type'  => 'blade',
                'path'  => 'admin::configuration.magic-ai.field.image-generation-platform',
            ], [
                'name'  => 'ai_model',
                'title' => 'admin::app.configuration.index.general.magic-ai.image-generation.ai-model',
                'type'  => 'blade',
                'path'  => 'admin::configuration.magic-ai.field.image-generation-model',
            ],
        ],
    ],
    [
        'key'    => 'general.magic_ai.translation',
        'name'   => 'admin::app.configuration.index.general.magic-ai.translation.title',
        'info'   => 'admin::app.configuration.index.general.magic-ai.translation.title-info',
        'sort'   => 4,
        'fields' => [
            [
                'name'  => 'enabled',
                'title' => 'admin::app.configuration.index.general.magic-ai.translation.enabled',
                'type'  => 'blade',
                'path'  => 'admin::configuration.magic-ai.field.translation-boolean',
            ], [
                'name'  => 'ai_platform',
                'title' => 'admin::app.configuration.index.general.magic-ai.translation.ai-platform',
                'type'  => 'blade',
                'path'  => 'admin::configuration.magic-ai.field.translation-platform',
            ], [
                'name'  => 'ai_model',
                'title' => 'admin::app.configuration.index.general.magic-ai.translation.translation-model',
                'type'  => 'blade',
                'path'  => 'admin::configuration.magic-ai.field.translation-model',
            ], [
                'name'  => 'replace',
                'title' => 'admin::app.configuration.index.general.magic-ai.translation.replace-existing-value',
                'type'  => 'blade',
                'path'  => 'admin::configuration.magic-ai.field.replace-toggle',
            ], [
                'name'  => 'source_channel',
                'title' => 'admin::app.configuration.index.general.magic-ai.translation.global-source-channel',
                'type'  => 'blade',
                'path'  => 'admin::configuration.magic-ai.field.channel',
            ], [
                'name'  => 'target_channel',
                'title' => 'admin::app.configuration.index.general.magic-ai.translation.target-channel',
                'type'  => 'blade',
                'path'  => 'admin::configuration.magic-ai.field.target-channel',
            ], [
                'name'  => 'source_locale',
                'title' => 'admin::app.configuration.index.general.magic-ai.translation.global-source-locale',
                'type'  => 'blade',
                'path'  => 'admin::configuration.magic-ai.field.locale',
            ], [
                'name'  => 'target_locale',
                'title' => 'admin::app.configuration.index.general.magic-ai.translation.target-locales',
                'type'  => 'blade',
                'path'  => 'admin::configuration.magic-ai.field.target-locale',
            ],
        ],
    ],

    /**
     * Agentic PIM — AI Agent Chat and autonomous workflows.
     */
    [
        'key'    => 'general.magic_ai.agentic_pim',
        'name'   => 'admin::app.configuration.index.general.magic-ai.agentic-pim.title',
        'info'   => 'admin::app.configuration.index.general.magic-ai.agentic-pim.title-info',
        'acl'    => 'ai-agent.general.agentic-pim',
        'sort'   => 1,
        'fields' => [
            [
                'name'  => 'enabled',
                'title' => 'admin::app.configuration.index.general.magic-ai.agentic-pim.enabled',
                'type'  => 'boolean',
                'info'  => 'admin::app.configuration.index.general.magic-ai.agentic-pim.enabled-info',
            ], [
                'name'          => 'open_by_default',
                'title'         => 'admin::app.configuration.index.general.magic-ai.agentic-pim.open-by-default',
                'type'          => 'boolean',
                'info'          => 'admin::app.configuration.index.general.magic-ai.agentic-pim.open-by-default-info',
                'default_value' => '0',
            ], [
                'name'          => 'max_steps',
                'title'         => 'admin::app.configuration.index.general.magic-ai.agentic-pim.max-steps',
                'type'          => 'select',
                'info'          => 'admin::app.configuration.index.general.magic-ai.agentic-pim.max-steps-info',
                'default_value' => '5',
                'options'       => [
                    ['title' => '3 (Fast)', 'value' => '3'],
                    ['title' => '5 (Default)', 'value' => '5'],
                    ['title' => '10 (Thorough)', 'value' => '10'],
                    ['title' => '15 (Maximum)', 'value' => '15'],
                ],
            ], [
                'name'          => 'daily_token_budget',
                'title'         => 'admin::app.configuration.index.general.magic-ai.agentic-pim.daily-token-budget',
                'type'          => 'number',
                'info'          => 'admin::app.configuration.index.general.magic-ai.agentic-pim.daily-token-budget-info',
                'default_value' => '0',
                'placeholder'   => '0 = unlimited, e.g. 500000',
            ], [
                'name'          => 'bulk_estimate_enabled',
                'title'         => 'admin::app.configuration.index.general.magic-ai.agentic-pim.bulk-estimate-enabled',
                'type'          => 'boolean',
                'info'          => 'admin::app.configuration.index.general.magic-ai.agentic-pim.bulk-estimate-enabled-info',
                'default_value' => '1',
            ], [
                'name'          => 'bulk_estimate_threshold',
                'title'         => 'admin::app.configuration.index.general.magic-ai.agentic-pim.bulk-estimate-threshold',
                'type'          => 'number',
                'info'          => 'admin::app.configuration.index.general.magic-ai.agentic-pim.bulk-estimate-threshold-info',
                'default_value' => '10',
                'validation'    => ['nullable', 'integer', 'min:1', 'max:1000'],
            ], [
                'name'  => 'auto_enrichment',
                'title' => 'admin::app.configuration.index.general.magic-ai.agentic-pim.auto-enrichment',
                'type'  => 'boolean',
                'info'  => 'admin::app.configuration.index.general.magic-ai.agentic-pim.auto-enrichment-info',
            ], [
                'name'  => 'quality_monitor',
                'title' => 'admin::app.configuration.index.general.magic-ai.agentic-pim.quality-monitor',
                'type'  => 'boolean',
                'info'  => 'admin::app.configuration.index.general.magic-ai.agentic-pim.quality-monitor-info',
            ], [
                'name'          => 'confidence_threshold',
                'title'         => 'admin::app.configuration.index.general.magic-ai.agentic-pim.confidence-threshold',
                'type'          => 'select',
                'info'          => 'admin::app.configuration.index.general.magic-ai.agentic-pim.confidence-threshold-info',
                'default_value' => '0.7',
                'options'       => [
                    ['title' => '0.5 (Lenient — auto-apply most suggestions)', 'value' => '0.5'],
                    ['title' => '0.7 (Balanced — default)', 'value' => '0.7'],
                    ['title' => '0.8 (Strict — only high-confidence changes)', 'value' => '0.8'],
                    ['title' => '0.9 (Very strict — almost everything needs review)', 'value' => '0.9'],
                ],
            ], [
                'name'          => 'approval_mode',
                'title'         => 'admin::app.configuration.index.general.magic-ai.agentic-pim.approval-mode',
                'type'          => 'select',
                'info'          => 'admin::app.configuration.index.general.magic-ai.agentic-pim.approval-mode-info',
                'default_value' => 'auto',
                'options'       => [
                    ['title' => 'Confirm & apply (propose values, ask to confirm, then execute)', 'value' => 'auto'],
                    ['title' => 'Strict confirm (always confirm + verify after every change)', 'value' => 'review'],
                    ['title' => 'Suggest only (describe changes but never execute)', 'value' => 'suggest'],
                ],
            ], [
                'name'  => 'custom_instructions',
                'title' => 'admin::app.configuration.index.general.magic-ai.agentic-pim.custom-instructions',
                'type'  => 'textarea',
                'info'  => 'admin::app.configuration.index.general.magic-ai.agentic-pim.custom-instructions-info',
            ],
        ],
    ], [
        'key'  => 'general.debug',
        'name' => 'admin::app.configuration.index.general.debug.title',
        'info' => 'admin::app.configuration.index.general.debug.info',
        'sort' => 4,
    ], [
        'key'    => 'general.debug.settings',
        'name'   => 'admin::app.configuration.index.general.debug.settings.title',
        'info'   => 'admin::app.configuration.index.general.debug.settings.info',
        'sort'   => 1,
        'fields' => [
            [
                'name'  => 'enabled',
                'title' => 'admin::app.configuration.index.general.debug.settings.enabled',
                'type'  => 'boolean',
            ], [
                'name'       => 'allowed_ips',
                'title'      => 'admin::app.configuration.index.general.debug.settings.allowed-ips',
                'type'       => 'text',
                'validation' => ['nullable', IpPatternRule::class],
            ],
        ],
    ], [
        'key'  => 'general.microsoft_sso',
        'name' => 'admin::app.configuration.index.general.microsoft-sso.title',
        'info' => 'admin::app.configuration.index.general.microsoft-sso.info',
        'sort' => 5,
    ], [
        'key'    => 'general.microsoft_sso.settings',
        'name'   => 'admin::app.configuration.index.general.microsoft-sso.settings.title',
        'info'   => 'admin::app.configuration.index.general.microsoft-sso.settings.info',
        'sort'   => 1,
        'fields' => [
            [
                'name'          => 'enabled',
                'title'         => 'admin::app.configuration.index.general.microsoft-sso.settings.enabled',
                'type'          => 'boolean',
                'default_value' => env('MICROSOFT_SSO_ENABLED', false) ? '1' : '0',
            ], [
                'name'  => 'redirect_uri',
                'title' => 'admin::app.configuration.index.general.microsoft-sso.settings.redirect-uri',
                'type'  => 'blade',
                'path'  => 'admin::configuration.sso-callback',
            ], [
                'name'          => 'tenant',
                'title'         => 'admin::app.configuration.index.general.microsoft-sso.settings.tenant',
                'type'          => 'text',
                'default_value' => env('MICROSOFT_SSO_TENANT', ''),
                'placeholder'   => 'common',
            ], [
                'name'          => 'client_id',
                'title'         => 'admin::app.configuration.index.general.microsoft-sso.settings.client-id',
                'type'          => 'text',
                'default_value' => env('MICROSOFT_SSO_CLIENT_ID', ''),
            ], [
                'name'        => 'client_secret',
                'title'       => 'admin::app.configuration.index.general.microsoft-sso.settings.client-secret',
                'type'        => 'password',
                'placeholder' => '••••••••',
            ],
        ],
    ], [
        'key'       => 'general.oidc_sso',
        'name'      => 'admin::app.configuration.index.general.oidc-sso.title',
        'info'      => 'admin::app.configuration.index.general.oidc-sso.info',
        'validator' => OidcSettingsValidator::class,
        'sort'      => 6,
    ], [
        'key'       => 'general.oidc_sso.settings',
        'name'      => 'admin::app.configuration.index.general.oidc-sso.settings.title',
        'info'      => 'admin::app.configuration.index.general.oidc-sso.settings.info',
        'validator' => OidcSettingsValidator::class,
        'sort'      => 1,
        'fields'    => [
            [
                'name'      => 'enabled',
                'title'     => 'admin::app.configuration.index.general.oidc-sso.settings.enabled',
                'type'      => 'boolean',
                'locked_by' => 'services.oidc_sso.enabled',
            ], [
                'name'     => 'redirect_uri',
                'title'    => 'admin::app.configuration.index.general.microsoft-sso.settings.redirect-uri',
                'type'     => 'blade',
                'path'     => 'admin::configuration.sso-callback',
                'provider' => 'oidc',
                'hint'     => 'admin::app.configuration.index.general.oidc-sso.settings.redirect-uri-info',
            ], [
                'name'        => 'issuer',
                'title'       => 'admin::app.configuration.index.general.oidc-sso.settings.issuer',
                'info'        => 'admin::app.configuration.index.general.oidc-sso.settings.issuer-info',
                'type'        => 'text',
                'placeholder' => 'https://idp.example.com/application/o/unopim/',
                'locked_by'   => 'services.oidc_sso.issuer',
            ], [
                'name'      => 'client_id',
                'title'     => 'admin::app.configuration.index.general.oidc-sso.settings.client-id',
                'type'      => 'text',
                'locked_by' => 'services.oidc_sso.client_id',
            ], [
                'name'        => 'client_secret',
                'title'       => 'admin::app.configuration.index.general.oidc-sso.settings.client-secret',
                'type'        => 'password',
                'placeholder' => '••••••••',
                'locked_by'   => 'services.oidc_sso.client_secret',
            ], [
                'name'        => 'scopes',
                'title'       => 'admin::app.configuration.index.general.oidc-sso.settings.scopes',
                'type'        => 'text',
                'placeholder' => 'openid profile email',
                'locked_by'   => 'services.oidc_sso.scopes',
            ], [
                'name'        => 'label',
                'title'       => 'admin::app.configuration.index.general.oidc-sso.settings.label',
                'type'        => 'text',
                'placeholder' => 'admin::app.users.sessions.sso-sign-in-with-oidc',
                'locked_by'   => 'services.oidc_sso.label',
            ], [
                'name'          => 'require_verified_email',
                'title'         => 'admin::app.configuration.index.general.oidc-sso.settings.verified-email',
                'info'          => 'admin::app.configuration.index.general.oidc-sso.settings.verified-email-info',
                'type'          => 'boolean',
                'default_value' => '1',
                'locked_by'     => 'services.oidc_sso.require_verified_email',
            ], [
                'name'      => 'auto_provision',
                'title'     => 'admin::app.configuration.index.general.oidc-sso.settings.auto-provision',
                'info'      => 'admin::app.configuration.index.general.oidc-sso.settings.auto-provision-info',
                'type'      => 'boolean',
                'locked_by' => 'services.oidc_sso.auto_provision',
            ], [
                'name'       => 'default_role',
                'title'      => 'admin::app.configuration.index.general.oidc-sso.settings.default-role',
                'info'       => 'admin::app.configuration.index.general.oidc-sso.settings.default-role-info',
                'type'       => 'select',
                'repository' => OidcSettings::class.'@roleOptions',
                'locked_by'  => 'services.oidc_sso.default_role',
            ], [
                'name'        => 'groups_claim',
                'title'       => 'admin::app.configuration.index.general.oidc-sso.settings.groups-claim',
                'type'        => 'text',
                'placeholder' => 'groups',
                'locked_by'   => 'services.oidc_sso.groups_claim',
            ], [
                'name'        => 'role_map',
                'title'       => 'admin::app.configuration.index.general.oidc-sso.settings.role-map',
                'info'        => 'admin::app.configuration.index.general.oidc-sso.settings.role-map-info',
                'type'        => 'textarea',
                'placeholder' => '{"unopim-admins": "Administrator"}',
                'locked_by'   => 'services.oidc_sso.role_map',
            ], [
                'name'          => 'rp_logout',
                'title'         => 'admin::app.configuration.index.general.oidc-sso.settings.rp-logout',
                'info'          => 'admin::app.configuration.index.general.oidc-sso.settings.rp-logout-info',
                'type'          => 'boolean',
                'default_value' => '1',
                'locked_by'     => 'services.oidc_sso.rp_logout',
            ],
        ],
    ], [
        'key'  => 'general.platform',
        'name' => 'admin::app.configuration.index.general.platform.title',
        'info' => 'admin::app.configuration.index.general.platform.info',
        'sort' => 7,
    ], [
        'key'    => 'general.platform.settings',
        'name'   => 'admin::app.configuration.index.general.platform.settings.title',
        'info'   => 'admin::app.configuration.index.general.platform.settings.info',
        'sort'   => 1,
        'fields' => [
            [
                'name'          => 'modules',
                'title'         => 'admin::app.configuration.index.general.platform.modules.title',
                'info'          => 'admin::app.configuration.index.general.platform.modules.info',
                'type'          => 'multiselect',
                'repository'    => ModuleGate::class.'@moduleOptions',
                'default_value' => 'pim',
                'validation'    => ['required', PlatformModuleSelection::class],
            ], [
                'name'               => 'hidden_sections',
                'title'              => 'admin::app.configuration.index.general.platform.hidden-sections.title',
                'info'               => 'admin::app.configuration.index.general.platform.hidden-sections.info',
                'type'               => 'multiselect',
                'repository'         => ModuleGate::class.'@hideableSectionOptions',
                'default_repository' => ModuleGate::class.'@defaultHiddenSections',
                'visible'            => ModuleGate::class.'@hasMultipleModules',
                'validation'         => ['nullable', HideableSections::class],
            ],
        ],
    ], [
        'key'  => 'emails',
        'name' => 'admin::app.configuration.index.emails.title',
        'info' => 'admin::app.configuration.index.emails.info',
        'sort' => 2,
    ], [
        'key'  => 'emails.configure',
        'name' => 'admin::app.configuration.index.emails.configure.title',
        'info' => 'admin::app.configuration.index.emails.configure.info',
        'sort' => 1,
    ], [
        'key'    => 'emails.configure.email_settings',
        'name'   => 'admin::app.configuration.index.emails.configure.email-settings.title',
        'info'   => 'admin::app.configuration.index.emails.configure.email-settings.info',
        'sort'   => 1,
        'fields' => [
            [
                'name'          => 'sender_name',
                'title'         => 'admin::app.configuration.index.emails.configure.email-settings.sender-name',
                'type'          => 'text',
                'default_value' => env('MAIL_FROM_NAME') ?: env('APP_NAME', 'UnoPim'),
            ], [
                'name'          => 'shop_email_from',
                'title'         => 'admin::app.configuration.index.emails.configure.email-settings.sender-email',
                'type'          => 'text',
                'validation'    => 'email',
                'default_value' => env('MAIL_FROM_ADDRESS'),
            ], [
                'name'          => 'admin_name',
                'title'         => 'admin::app.configuration.index.emails.configure.email-settings.admin-name',
                'type'          => 'text',
                'default_value' => env('MAIL_FROM_NAME') ?: env('APP_NAME', 'UnoPim'),
            ], [
                'name'          => 'admin_email',
                'title'         => 'admin::app.configuration.index.emails.configure.email-settings.admin-email',
                'type'          => 'text',
                'validation'    => 'email',
                'default_value' => env('MAIL_FROM_ADDRESS'),
            ], [
                'name'          => 'mail_host',
                'title'         => 'admin::app.configuration.index.emails.configure.email-settings.smtp-host',
                'type'          => 'text',
                'default_value' => env('MAIL_HOST'),
            ], [
                'name'          => 'mail_port',
                'title'         => 'admin::app.configuration.index.emails.configure.email-settings.smtp-port',
                'type'          => 'text',
                'default_value' => env('MAIL_PORT'),
            ], [
                'name'          => 'mail_username',
                'title'         => 'admin::app.configuration.index.emails.configure.email-settings.smtp-username',
                'type'          => 'text',
                'default_value' => env('MAIL_USERNAME'),
            ], [
                'name'        => 'mail_password',
                'title'       => 'admin::app.configuration.index.emails.configure.email-settings.smtp-password',
                'type'        => 'password',
                'placeholder' => '••••••••',
            ], [
                'name'          => 'mail_encryption',
                'title'         => 'admin::app.configuration.index.emails.configure.email-settings.smtp-encryption',
                'type'          => 'select',
                'default_value' => env('MAIL_ENCRYPTION', 'tls'),
                'options'       => [
                    ['title' => 'None', 'value' => 'none'],
                    ['title' => 'TLS', 'value' => 'tls'],
                    ['title' => 'SSL', 'value' => 'ssl'],
                ],
            ],
        ],
    ],
];
