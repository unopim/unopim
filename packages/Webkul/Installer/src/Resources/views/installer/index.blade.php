<!DOCTYPE html>
<html
    lang="{{ str_replace('_', '-', app()->getLocale()) }}"
    dir="{{ in_array(app()->getLocale(), ['ar_AE']) ? 'rtl' : 'ltr' }}"
>
    <head>
        <title>
            @lang('installer::app.installer.index.title')
        </title>

        <meta charset="UTF-8">
        <meta http-equiv="X-UA-Compatible" content="IE=edge">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="base-url" content="{{ url()->to('/') }}">

        @stack('meta')

        @php
            $validationPlaceholders = ['attribute' => '{field}', 'max' => '{0}'];

            $validationMessages = [
                'no_surrounding_space' => trans('core::validation.password-surrounding-whitespace', $validationPlaceholders),
                'max_bytes'            => trans('installer::app.installer.index.create-administrator.password-max-bytes', $validationPlaceholders),
            ];
        @endphp

        <script>
            window.installerValidationMessages = {!! json_encode($validationMessages, JSON_HEX_TAG | JSON_HEX_AMP) !!};
        </script>

        @unoPimVite(['src/Resources/assets/css/app.css', 'src/Resources/assets/js/app.js'], 'installer')

        <link
            type="image/x-icon"
            href="{{ unopim_asset('images/favicon.svg') }}"
            rel="shortcut icon"
            sizes="16x16"
        />

        @stack('styles')
    </head>

    @php
        $locales = [
            'ar_AE',
            'ca_ES',
            'da_DK',
            'de_DE',
            'en_AU',
            'en_CA',
            'en_GB',
            'en_NZ',
            'en_US',
            'es_ES',
            'es_VE',
            'fi_FI',
            'fr_CA',
            'fr_FR',
            'hi_IN',
            'hr_HR',
            'it_IT',
            'ja_JP',
            'ko_KR',
            'nl_NL',
            'no_NO',
            'pl_PL',
            'pt_BR',
            'pt_PT',
            'ro_RO',
            'ru_RU',
            'sv_SE',
            'tl_PH',
            'tr_TR',
            'uk_UA',
            'vi_VN',
            'zh_CN',
            'zh_TW',
        ];

        $currencies = [
            'AED' => 'dirham',
            'AFN' => 'israeli',
            'CAD' => 'dollar',
            'CNY' => 'chinese-yuan',
            'EUR' => 'euro',
            'GBP' => 'pound',
            'INR' => 'rupee',
            'IRR' => 'iranian',
            'JPY' => 'japanese-yen',
            'RUB' => 'russian-ruble',
            'SAR' => 'saudi',
            'TRY' => 'turkish-lira',
            'UAH' => 'ukrainian-hryvnia',
            'USD' => 'usd',
        ];

        $addOnIcons = [
            'dam' => '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2"></rect><circle cx="8.5" cy="8.5" r="1.5"></circle><path d="m21 15-5-5L5 21"></path></svg>',
        ];

        $stepperItems = [
            'start'                 => 'installer::app.installer.index.start.main',
            'systemRequirements'    => 'installer::app.installer.index.server-requirements.title',
            'envDatabase'           => 'installer::app.installer.index.environment-configuration.title',
            'envConfiguration'      => 'installer::app.installer.index.environment-configuration.step-title',
            'createAdmin'           => 'installer::app.installer.index.create-administrator.title',
            'addOns'                => 'installer::app.installer.index.add-ons.title-step',
            'readyForInstallation'  => 'installer::app.installer.index.ready-for-installation.title',
            'installationCompleted' => 'installer::app.installer.index.installation-completed.title',
        ];
    @endphp

    <body class="bg-gray-50">
        <div id="app">
            <v-server-requirements
                :optional-packages='@json($optionalPackages)'
                cloud-hosting-url="{{ $cloudHostingUrl }}"
            ></v-server-requirements>
        </div>

        @pushOnce('scripts')
            <script type="text/x-template" id="v-server-requirements-template">
                <div class="h-screen supports-[height:100dvh]:h-dvh flex flex-col bg-gray-50 font-inter">
                    <!-- Persistent Cloud Hosting Top Bar (every step) -->
                    <div class="sticky top-0 z-[10050] w-full">
                        <div class="flex items-center gap-2 px-3 sm:gap-4 sm:px-5 h-12 text-[13.5px] bg-gradient-to-r from-cloud-start to-cloud-end text-white">
                            <div class="flex items-center gap-3 min-w-0 flex-1">
                                <span class="inline-flex shrink-0">
                                    <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="M17.5 19a4.5 4.5 0 0 0 .5-8.97A6 6 0 0 0 6.2 9.1 4 4 0 0 0 6.5 19z"></path>
                                    </svg>
                                </span>

                                <span class="inline-flex items-center h-5 px-[9px] rounded-full text-[10px] font-extrabold tracking-[0.06em] uppercase shrink-0 bg-white/[0.18] text-white">
                                    @lang('installer::app.installer.index.cloud-bar.tag')
                                </span>

                                <span class="min-w-0 truncate font-medium">
                                    @lang('installer::app.installer.index.cloud-bar.message')
                                </span>
                            </div>

                            <select
                                class="min-w-0 max-w-[38%] sm:max-w-none sm:shrink-0 h-[30px] rounded-lg border-0 bg-white/[0.18] text-white text-[12.5px] font-semibold px-2 cursor-pointer focus:outline-none [&>option]:text-gray-800"
                                onchange="window.location.href = window.location.pathname + '?locale=' + this.value"
                                aria-label="@lang('installer::app.installer.index.wizard-language')"
                            >
                                @foreach ($locales as $value)
                                    <option value="{{ $value }}" @selected(app()->getLocale() === $value)>
                                        {{ Locale::getDisplayName($value, app()->getLocale()) }}
                                    </option>
                                @endforeach
                            </select>

                            <a
                                href="{{ $cloudHostingUrl }}"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="shrink-0 inline-flex items-center gap-1.5 h-[30px] px-[14px] rounded-lg text-[12.5px] font-bold no-underline whitespace-nowrap transition-all bg-white text-cloud-start hover:-translate-y-px hover:shadow-cloud-cta"
                            >
                                @lang('installer::app.installer.index.cloud-bar.cta')

                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M5 12h14 M13 6l6 6-6 6"></path>
                                </svg>
                            </a>
                        </div>
                    </div>

                    <!-- Two-column shell -->
                    <div class="min-h-0 flex-1 w-full flex items-center justify-center px-4 lg:px-6 py-[clamp(.5rem,3vh,2.5rem)]">
                        <div class="h-full w-full max-w-[1180px] flex flex-col gap-3 lg:flex-row lg:gap-12 lg:items-center">
                            <!-- LEFT: brand + vertical stepper -->
                            <aside class="max-h-full overflow-y-auto w-full lg:w-[320px] shrink-0">
                                <div class="lg:sticky lg:top-[88px]">
                                    <img
                                        class="hidden lg:block h-9 mb-8"
                                        src="{{ unopim_asset('images/logo.svg') }}"
                                        alt="@lang('installer::app.installer.index.unopim-logo')"
                                    >

                                    <div class="hidden lg:grid gap-1.5 mb-8">
                                        <p class="text-gray-800 text-[20px] font-bold !leading-snug">
                                            @lang('installer::app.installer.index.installation-title')
                                        </p>

                                        <p class="text-gray-600 text-[14px] !leading-normal">
                                            @lang('installer::app.installer.index.installation-info')
                                        </p>
                                    </div>

                                    <!-- Vertical Stepper -->
                                    <ol class="px-0.5 grid gap-1">
                                        @foreach ($stepperItems as $stepKey => $stepLabel)
                                            <li class="hidden aria-[current=step]:flex lg:flex items-center gap-3 py-2" :aria-current="activeStepIndex === {{ $loop->index }} ? 'step' : null">
                                                <span
                                                    class="flex items-center justify-center w-7 h-7 rounded-full text-[12px] font-bold shrink-0 transition-colors"
                                                    :class="activeStepIndex > {{ $loop->index }}
                                                        ? 'bg-primary-700 text-white'
                                                        : (activeStepIndex === {{ $loop->index }}
                                                            ? 'bg-primary-100 text-primary-700 ring-2 ring-primary-700'
                                                            : 'bg-gray-100 text-gray-400')"
                                                >
                                                    <svg
                                                        v-if="activeStepIndex > {{ $loop->index }}"
                                                        width="15" height="15" viewBox="0 0 24 24"
                                                        fill="none" stroke="currentColor" stroke-width="3"
                                                        stroke-linecap="round" stroke-linejoin="round"
                                                    >
                                                        <path d="M20 6 9 17l-5-5"></path>
                                                    </svg>

                                                    <span v-else>{{ $loop->iteration }}</span>
                                                </span>

                                                <span
                                                    class="text-[14px] transition-colors"
                                                    :class="activeStepIndex === {{ $loop->index }}
                                                        ? 'font-bold text-gray-800'
                                                        : (activeStepIndex > {{ $loop->index }} ? 'font-semibold text-gray-700' : 'text-gray-500')"
                                                >
                                                    @lang($stepLabel)
                                                </span>
                                            </li>
                                        @endforeach
                                    </ol>
                                </div>
                            </aside>

                            <!-- RIGHT: card panels -->
                            <main class="flex flex-1 flex-col justify-center h-full min-h-0 min-w-0">
                                <!-- Start -->
                                <div
                                    class="flex min-h-0 flex-col w-full bg-white rounded-xl shadow-step-card border border-gray-200"
                                    v-if="currentStep == 'start'"
                                >
                                    <x-installer::form
                                        v-slot="{ meta, errors, handleSubmit }"
                                        as="div"
                                        class="flex min-h-0 flex-col"
                                        ref="start"
                                    >
                                        <form class="flex min-h-0 flex-col"
                                            @submit.prevent="handleSubmit($event, setLocale)"
                                            enctype="multipart/form-data"
                                            ref="multiLocaleForm"
                                        >
                                            <div class="flex shrink-0 justify-between items-center gap-2.5 px-6 py-4 border-b border-gray-200">
                                                <p class="text-[18px] text-gray-800 font-bold">
                                                    @lang('installer::app.installer.index.start.welcome-title',['version' => core()->version()])
                                                </p>
                                            </div>

                                            <div class="relative min-h-0 overflow-y-auto [&>*]:shrink-0 px-6 py-6">
                                                <p class="text-gray-600 text-[14px] !leading-normal mb-6">
                                                    @lang('installer::app.installer.index.installation-description')
                                                </p>

                                                <x-installer::form.control-group class="mb-2.5">
                                                    <x-installer::form.control-group.label>
                                                        @lang('installer::app.installer.index.wizard-language')
                                                    </x-installer::form.control-group.label>

                                                    <x-installer::form.control-group.control
                                                        type="select"
                                                        name="locale"
                                                        rules="required"
                                                        :value="app()->getLocale()"
                                                        :label="trans('installer::app.installer.index.start.locale')"
                                                        @change="$refs.multiLocaleForm.submit();"
                                                    >
                                                        <option
                                                            value=""
                                                            disabled
                                                        >
                                                            @lang('installer::app.installer.index.start.select-locale')
                                                        </option>

                                                        @foreach ($locales as $value)
                                                            <option value="{{ $value }}">
                                                                {{ Locale::getDisplayName($value, app()->getLocale()) }}
                                                            </option>
                                                        @endforeach
                                                    </x-installer::form.control-group.control>

                                                    <x-installer::form.control-group.error control-name="locale" />
                                                </x-installer::form.control-group>
                                            </div>

                                            <div class="flex shrink-0 px-6 py-4 justify-end items-center border-t border-gray-200">
                                                <button
                                                    type="button"
                                                    class="px-4 py-2 bg-primary-700 border border-primary-700 rounded-lg text-white text-[14px] font-semibold cursor-pointer hover:opacity-90"
                                                    tabindex="0"
                                                    @click="nextForm"
                                                >
                                                    @lang('installer::app.installer.index.continue')
                                                </button>
                                            </div>
                                        </form>
                                    </x-installer::form>
                                </div>

                                <!-- System Requirements -->
                                <div
                                    class="flex min-h-0 flex-col w-full bg-white rounded-xl shadow-step-card border border-gray-200"
                                    v-if="currentStep == 'systemRequirements'"
                                >
                                    <div class="flex shrink-0 justify-between items-center gap-2.5 px-6 py-4 border-b border-gray-200">
                                        <p class="text-[18px] text-gray-800 font-bold">
                                            @lang('installer::app.installer.index.server-requirements.title')
                                        </p>
                                    </div>

                                    <div class="relative min-h-0 overflow-y-auto [&>*]:shrink-0 grid grid-cols-2 gap-x-8 gap-y-3 px-6 py-6 border-b border-gray-200 max-sm:grid-cols-1">
                                        <div class="flex gap-1.5 items-center">
                                            <span class="{{ $phpVersion['supported'] ? 'icon-tick text-[20px] text-green-500' : 'icon-cancel text-[20px] text-red-500' }}"></span>

                                            <p class="text-[14px] text-gray-700 font-semibold">
                                                @lang('installer::app.installer.index.server-requirements.php') <span class="font-normal text-gray-600">(@lang('installer::app.installer.index.server-requirements.php-version'))</span>
                                            </p>
                                        </div>

                                        @foreach ($requirements['requirements'] as $requirement)
                                            @foreach ($requirement as $key => $item)
                                                <div class="flex gap-1.5 items-center">
                                                    <span class="{{ $item ? 'icon-tick text-green-500' : 'icon-cancel text-red-500' }} text-[20px]"></span>

                                                    <p class="text-[14px] text-gray-700 font-semibold">
                                                        @lang('installer::app.installer.index.server-requirements.' . $key)
                                                    </p>
                                                </div>
                                            @endforeach
                                        @endforeach
                                    </div>

                                    @php
                                        $hasRequirement = false;

                                        foreach ($requirements['requirements']['php'] as $value) {
                                            if (!$value) {
                                                $hasRequirement = true;
                                                break;
                                            }
                                        }
                                    @endphp

                                    <div class="flex shrink-0 px-6 py-4 justify-between items-center">
                                        <button
                                            type="button"
                                            class="inline-flex items-center px-4 py-2 rounded-lg border border-primary-700 text-primary-700 text-[14px] font-semibold cursor-pointer hover:bg-primary-50 transition-all"
                                            @click="back"
                                        >
                                            @lang('installer::app.installer.index.back')
                                        </button>

                                        <div
                                            class="{{ $hasRequirement ? 'opacity-50 cursor-not-allowed' : ''}} px-4 py-2 bg-primary-700 border border-primary-700 rounded-lg text-white text-[14px] font-semibold cursor-pointer {{ $hasRequirement ?: 'hover:opacity-90' }}"
                                            @click="nextForm"
                                            tabindex="0"
                                        >
                                            @lang('installer::app.installer.index.continue')
                                        </div>
                                    </div>
                                </div>

                                <!-- Environment Configuration Database -->
                                <div
                                    class="flex min-h-0 flex-col w-full bg-white rounded-xl shadow-step-card border border-gray-200"
                                    v-if="currentStep == 'envDatabase'"
                                >
                                    <div class="flex shrink-0 justify-between items-center gap-2.5 px-6 py-4 border-b border-gray-200">
                                        <p class="text-[18px] text-gray-800 font-bold">
                                            @lang('installer::app.installer.index.environment-configuration.title')
                                        </p>
                                    </div>

                                    <div class="relative min-h-0 overflow-y-auto [&>*]:shrink-0 flex flex-col gap-3 px-6 py-6 border-b border-gray-200">
                                        <div class="flex items-start gap-2 p-3 rounded-lg bg-warning/10 text-gray-800 text-[13px]">
                                            <i class="icon-limited !text-black"></i>

                                            @lang('installer::app.installer.index.environment-configuration.env-readonly-note')
                                        </div>

                                        <div class="grid grid-cols-2 gap-x-6 gap-y-3 max-sm:grid-cols-1">
                                            @foreach ([
                                                'default-url'         => $environmentSummary['app_url'],
                                                'database-connection' => $environmentSummary['connection'],
                                                'database-hostname'   => $environmentSummary['host'],
                                                'database-port'       => $environmentSummary['port'],
                                                'database-name'       => $environmentSummary['database'],
                                                'database-username'   => $environmentSummary['username'],
                                                'database-prefix'     => $environmentSummary['prefix'],
                                            ] as $label => $value)
                                                <div class="flex flex-col gap-1">
                                                    <span class="text-[13px] font-semibold text-gray-600">
                                                        @lang("installer::app.installer.index.environment-configuration.$label")
                                                    </span>

                                                    <span class="text-[14px] text-gray-800 break-all">
                                                        {{ $value !== '' ? $value : '—' }}
                                                    </span>
                                                </div>
                                            @endforeach
                                        </div>
                                    </div>

                                    <p v-if="databaseError" role="alert" class="shrink-0 mt-1 px-6 text-red-600 text-xs italic" v-text="databaseError"></p>

                                    <div class="flex shrink-0 px-6 py-4 justify-between items-center">
                                        <button
                                            type="button"
                                            class="inline-flex items-center px-4 py-2 rounded-lg border border-primary-700 text-primary-700 text-[14px] font-semibold cursor-pointer hover:bg-primary-50 transition-all"
                                            @click="back"
                                        >
                                            @lang('installer::app.installer.index.back')
                                        </button>

                                        <button
                                            type="button"
                                            class="px-4 py-2 bg-primary-700 border border-primary-700 rounded-lg text-white text-[14px] font-semibold"
                                            tabindex="0"
                                            @click="checkDatabase"
                                            :class="!databaseCredentialsComplete || checkingDatabase ? 'opacity-50 cursor-not-allowed' : 'cursor-pointer hover:opacity-90'"
                                            :disabled="!databaseCredentialsComplete || checkingDatabase"
                                        >
                                            @lang('installer::app.installer.index.continue')
                                        </button>
                                    </div>
                                </div>

                                <!-- Installation Processing (live terminal) -->
                                <div
                                    class="flex min-h-0 flex-col w-full bg-white rounded-xl shadow-step-card border border-gray-200"
                                    v-if="currentStep == 'installProgress'"
                                >
                                    <div class="flex shrink-0 justify-between items-center gap-2.5 px-6 py-4 border-b border-gray-200">
                                        <p class="text-[18px] text-gray-800 font-bold">
                                            @lang('installer::app.installer.index.installation-processing.title')
                                        </p>
                                    </div>

                                    <div class="relative min-h-0 overflow-y-auto [&>*]:shrink-0 flex flex-col gap-3 px-6 py-6">
                                        <div class="flex items-center gap-2.5">
                                            <img
                                                v-if="installing"
                                                class="animate-spin h-5 w-5"
                                                src="{{ unopim_asset('images/installer/spinner.svg', 'installer') }}"
                                                alt="Loading"
                                            />

                                            <p class="text-[15px] text-gray-800 font-bold">
                                                @lang('installer::app.installer.index.terminal.title')
                                            </p>
                                        </div>

                                        <!-- Read-only terminal -->
                                        <div
                                            ref="terminal"
                                            class="bg-gray-900 text-gray-100 font-mono text-[12.5px] rounded-lg p-4 max-h-[460px] overflow-y-auto"
                                            role="log"
                                            aria-live="polite"
                                        >
                                            <pre
                                                v-for="(line, index) in terminalLines"
                                                :key="index"
                                                class="whitespace-pre-wrap break-words leading-relaxed"
                                            >@{{ line }}</pre>
                                        </div>
                                    </div>
                                </div>

                                <!-- Environment Configuration .ENV -->
                                <div
                                    class="flex min-h-0 flex-col w-full bg-white rounded-xl shadow-step-card border border-gray-200"
                                    v-if="currentStep == 'envConfiguration'"
                                >
                                    <x-installer::form
                                        v-slot="{ meta, errors, handleSubmit }"
                                        as="div"
                                        class="flex min-h-0 flex-col"
                                        ref="envSetup"
                                    >
                                        <form class="flex min-h-0 flex-col"
                                            @submit.prevent="handleSubmit($event, nextForm)"
                                            enctype="multipart/form-data"
                                        >
                                            <div class="flex shrink-0 justify-between items-center gap-2.5 px-6 py-4 border-b border-gray-200">
                                                <p class="text-[18px] text-gray-800 font-bold">
                                                    @lang('installer::app.installer.index.environment-configuration.step-title')
                                                </p>
                                            </div>

                                            <div class="relative min-h-0 overflow-y-auto [&>*]:shrink-0 flex flex-col gap-3 px-6 py-6 border-b border-gray-200 max-h-[484px]">

                                                <div class="flex items-start gap-2 p-3 rounded-lg bg-amber-100 text-gray-800 text-[13px]">
                                                    <i class="icon-limited !text-black"></i>

                                                    @lang('installer::app.installer.index.environment-configuration.warning-message')
                                                </div>

                                                <label class="flex items-center gap-2 text-sm font-semibold">
                                                    <input type="checkbox" v-model="enableElasticsearch" @disabled(config('elasticsearch.enabled'))>
                                                    @lang('installer::app.installer.index.environment-configuration.elasticsearch-enable')
                                                </label>
                                                <p class="text-sm text-gray-600">
                                                    @lang('installer::app.installer.index.environment-configuration.elasticsearch-info')
                                                </p>

                                                <div v-if="enableElasticsearch" class="flex flex-col gap-3">
                                                    <p class="flex items-start gap-2 p-3 rounded-lg bg-warning/10 text-gray-800 text-[13px]">
                                                        <i class="icon-limited !text-black" aria-hidden="true"></i>
                                                        @lang('installer::app.installer.index.environment-configuration.search-env-note')
                                                    </p>

                                                    <dl class="grid grid-cols-2 gap-x-6 gap-y-3 max-sm:grid-cols-1" v-pre>
                                                        @foreach ($searchSummary as $key => $value)
                                                            <div class="flex flex-col gap-1">
                                                                <dt class="text-[13px] font-semibold text-gray-600">{{ $key }}</dt>
                                                                <dd class="text-[14px] text-gray-800 break-all">
                                                                    {{ is_bool($value) ? trans('installer::app.installer.index.environment-configuration.'.($value ? 'configured' : 'not-configured')) : (filled($value) ? $value : '—') }}
                                                                </dd>
                                                            </div>
                                                        @endforeach
                                                    </dl>

                                                    <div role="status" aria-live="polite" class="text-[13px]">
                                                        <span v-if="searchStatus === 'checking'">@lang('installer::app.installer.index.environment-configuration.search-checking')</span>
                                                        <span v-if="searchStatus === 'connected'">@lang('installer::app.installer.index.environment-configuration.search-connected')</span>
                                                        <template v-if="searchStatus === 'failed'">
                                                            <p class="text-red-600 text-xs italic">@{{ searchError }}</p>
                                                            <button type="button" class="text-primary-700 underline" @click="checkElasticsearch">
                                                                @lang('installer::app.installer.index.environment-configuration.search-retry')
                                                            </button>
                                                        </template>
                                                    </div>
                                                </div>

                                                <div class="flex gap-2.5">
                                                    <!-- Application Default Locale -->
                                                    <x-installer::form.control-group class="w-full">
                                                        <x-installer::form.control-group.label class="required">
                                                            @lang('installer::app.installer.index.environment-configuration.default-locale')
                                                        </x-installer::form.control-group.label>

                                                        <x-installer::form.control-group.control
                                                            type="select"
                                                            name="app_locale"
                                                            value="{{ app()->getLocale() }}"
                                                            rules="required"
                                                            :aria-label="trans('installer::app.installer.index.environment-configuration.default-locale')"
                                                            :label="trans('installer::app.installer.index.environment-configuration.default-locale')"
                                                        >
                                                            @foreach ($locales as $value)
                                                                <option value="{{ $value }}">
                                                                {{ Locale::getDisplayName($value, app()->getLocale()) }}
                                                                </option>
                                                            @endforeach
                                                        </x-installer::form.control-group.control>

                                                        <x-installer::form.control-group.error control-name="app_locale" />
                                                    </x-installer::form.control-group>

                                                    <!-- Application Default Currency -->
                                                    <x-installer::form.control-group class="w-full">
                                                        <x-installer::form.control-group.label class="required">
                                                            @lang('installer::app.installer.index.environment-configuration.default-currency')
                                                        </x-installer::form.control-group.label>

                                                        <x-installer::form.control-group.control
                                                            type="select"
                                                            name="app_currency"
                                                            ::value="envConfigData.app_currency ?? 'USD'"
                                                            :aria-label="trans('installer::app.installer.index.environment-configuration.default-currency')"
                                                            rules="required"
                                                            :label="trans('installer::app.installer.index.environment-configuration.default-currency')"
                                                        >
                                                            <option value="" disabled>@lang('installer::app.installer.index.environment-configuration.default-currency')</option>

                                                            @foreach ($currencies as $value => $label)
                                                                <option value="{{ $value }}" @if($value == 'USD') selected @endif>
                                                                    @lang("installer::app.installer.index.environment-configuration.$label")
                                                                </option>
                                                            @endforeach
                                                        </x-installer::form.control-group.control>

                                                        <x-installer::form.control-group.error control-name="app_currency" />
                                                    </x-installer::form.control-group>
                                                </div>

                                                <div class="flex flex-col gap-4">
                                                    <x-installer::form.control-group class="w-full">
                                                        <x-installer::form.control-group.label class="required">
                                                            @lang('installer::app.installer.index.environment-configuration.allowed-locales')
                                                        </x-installer::form.control-group.label>

                                                        <!-- Allowed Locales -->
                                                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-x-3 max-h-[176px] overflow-y-auto rounded-lg border border-gray-200 p-1.5 mt-1 relative">
                                                        @foreach ($locales as $key)
                                                            <x-installer::form.control-group class="flex gap-2 w-full min-w-0 !mb-0 p-1 cursor-pointer select-none">
                                                                @php
                                                                    $selectedOption = ($key == config('app.locale'));
                                                                @endphp

                                                                <x-installer::form.control-group.control
                                                                    type="hidden"
                                                                    :name="$key"
                                                                    :value="(bool) $selectedOption"
                                                                />

                                                                <x-installer::form.control-group.control
                                                                    type="checkbox"
                                                                    :id="'allowed_locale[' . $key . ']'"
                                                                    :name="$key"
                                                                    :for="'allowed_locale[' . $key . ']'"
                                                                    value="1"
                                                                    :checked="(bool) $selectedOption"
                                                                    :disabled="(bool) $selectedOption"
                                                                    @change="pushAllowedLocales"
                                                                />

                                                                <x-installer::form.control-group.label
                                                                    for="allowed_locale[{{ $key }}]"
                                                                    class="!text-[14px] !font-semibold cursor-pointer"
                                                                >
                                                                    {{ Locale::getDisplayName($key, app()->getLocale()) }}
                                                                </x-installer::form.control-group.label>
                                                            </x-installer::form.control-group>
                                                        @endforeach
                                                        </div>
                                                    </x-installer::form.control-group>

                                                    <x-installer::form.control-group class="w-full">
                                                        <x-installer::form.control-group.label class="required">
                                                            @lang('installer::app.installer.index.environment-configuration.allowed-currencies')
                                                        </x-installer::form.control-group.label>

                                                        <!-- Allowed Currencies -->
                                                        <div class="grid grid-cols-2 md:grid-cols-3 gap-x-3 max-h-[176px] overflow-y-auto rounded-lg border border-gray-200 p-1.5 mt-1 relative">
                                                        @foreach ($currencies as $key => $currency)
                                                            <x-installer::form.control-group class="flex gap-2 w-full min-w-0 !mb-0 p-1 cursor-pointer select-none">
                                                                @php
                                                                    $selectedOption = $key == config('app.currency');
                                                                @endphp

                                                                <x-installer::form.control-group.control
                                                                    type="hidden"
                                                                    :name="$key"
                                                                    :value="(bool) $selectedOption"
                                                                />

                                                                <x-installer::form.control-group.control
                                                                    type="checkbox"
                                                                    :id="'currency[' . $key . ']'"
                                                                    :name="$key"
                                                                    value="1"
                                                                    :for="'currency[' . $key . ']'"
                                                                    :checked="(bool) $selectedOption"
                                                                    :disabled="(bool) $selectedOption"
                                                                    @change="pushAllowedCurrency"
                                                                />

                                                                <x-installer::form.control-group.label
                                                                    for="currency[{{ $key }}]"
                                                                    class="!text-[14px] !font-semibold cursor-pointer"
                                                                >
                                                                    @lang("installer::app.installer.index.environment-configuration.$currency")
                                                                </x-installer::form.control-group.label>
                                                            </x-installer::form.control-group>
                                                        @endforeach
                                                        </div>
                                                    </x-installer::form.control-group>
                                                </div>

                                            </div>

                                            <div class="flex shrink-0 px-6 py-4 justify-between items-center">
                                                <button
                                                    type="button"
                                                    class="inline-flex items-center px-4 py-2 rounded-lg border border-primary-700 text-primary-700 text-[14px] font-semibold cursor-pointer hover:bg-primary-50 transition-all"
                                                    @click="back"
                                                >
                                                    @lang('installer::app.installer.index.back')
                                                </button>

                                                <button
                                                    type="submit"
                                                    class="px-4 py-2 bg-primary-700 border border-primary-700 rounded-lg text-white text-[14px] font-semibold"
                                                    :disabled="enableElasticsearch && searchStatus !== 'connected'"
                                                    :class="enableElasticsearch && searchStatus !== 'connected' ? 'opacity-50 cursor-not-allowed' : 'cursor-pointer hover:opacity-90'"
                                                    tabindex="0"
                                                >
                                                    @lang('installer::app.installer.index.continue')
                                                </button>
                                            </div>
                                        </form>
                                    </x-installer::form>
                                </div>

                                <!-- Create Administrator -->
                                <div
                                    class="flex min-h-0 flex-col w-full bg-white rounded-xl shadow-step-card border border-gray-200"
                                    v-if="currentStep == 'createAdmin'"
                                >
                                    <x-installer::form
                                        v-slot="{ meta, errors, handleSubmit }"
                                        as="div"
                                        class="flex min-h-0 flex-col"
                                        ref="createAdmin"
                                    >
                                        <form class="flex min-h-0 flex-col"
                                            @submit.prevent="handleSubmit($event, FormSubmit)"
                                            enctype="multipart/form-data"
                                        >
                                            <div class="flex shrink-0 justify-between items-center gap-2.5 px-6 py-4 border-b border-gray-200">
                                                <p class="text-[18px] text-gray-800 font-bold">
                                                    @lang('installer::app.installer.index.create-administrator.title')
                                                </p>
                                            </div>

                                            <div class="relative min-h-0 overflow-y-auto [&>*]:shrink-0 flex flex-col gap-3 px-6 py-6 border-b border-gray-200 max-h-[484px]">
                                                <!-- Admin -->
                                                <x-installer::form.control-group class="mb-2.5">
                                                    <x-installer::form.control-group.label class="required">
                                                        @lang('installer::app.installer.index.create-administrator.admin')
                                                    </x-installer::form.control-group.label>

                                                    <x-installer::form.control-group.control
                                                        type="text"
                                                        name="admin"
                                                        rules="required|min:2|max:60|regex:^[a-zA-Z0-9\s'\u0600-\u06FF\u0750-\u077F]+$"
                                                        value="Admin"
                                                        :label="trans('installer::app.installer.index.create-administrator.admin')"
                                                        :placeholder="trans('installer::app.installer.index.create-administrator.unopim')"
                                                    />

                                                    <x-installer::form.control-group.error control-name="admin" />
                                                </x-installer::form.control-group>

                                                <!-- Email -->
                                                <x-installer::form.control-group class="mb-2.5">
                                                    <x-installer::form.control-group.label class="required">
                                                        @lang('installer::app.installer.index.create-administrator.email')
                                                    </x-installer::form.control-group.label>

                                                    <x-installer::form.control-group.control
                                                        type="text"
                                                        name="email"
                                                        rules="required|email|max:191"
                                                        value="admin@example.com"
                                                        :label="trans('installer::app.installer.index.create-administrator.email')"
                                                        :placeholder="trans('installer::app.installer.index.create-administrator.email-address')"
                                                    />

                                                    <x-installer::form.control-group.error control-name="email" />
                                                </x-installer::form.control-group>

                                                <!-- Password -->
                                                <x-installer::form.control-group class="mb-2.5">
                                                    <x-installer::form.control-group.label class="required">
                                                        @lang('installer::app.installer.index.create-administrator.password')
                                                    </x-installer::form.control-group.label>

                                                    <x-installer::form.control-group.control
                                                        type="password"
                                                        name="password"
                                                        rules="required|min:{{ config('admin.auth.password_min', 8) }}|max_bytes:72|no_surrounding_space"
                                                        :label="trans('installer::app.installer.index.create-administrator.password')"
                                                        autocomplete="new-password"
                                                        reveal
                                                    />

                                                    <x-installer::form.control-group.error control-name="password" />
                                                </x-installer::form.control-group>

                                                <!-- Confirm Password -->
                                                <x-installer::form.control-group class="mb-2.5">
                                                    <x-installer::form.control-group.label class="required">
                                                        @lang('installer::app.installer.index.create-administrator.confirm-password')
                                                    </x-installer::form.control-group.label>

                                                    <x-installer::form.control-group.control
                                                        type="password"
                                                        name="confirm_password"
                                                        rules="required|confirmed:@password"
                                                        :label="trans('installer::app.installer.index.create-administrator.confirm-password')"
                                                        autocomplete="new-password"
                                                        reveal
                                                    />

                                                    <x-installer::form.control-group.error control-name="confirm_password" />
                                                </x-installer::form.control-group>

                                                <!-- User Default Timezone -->
                                                <x-installer::form.control-group class="mb-2.5">
                                                    <x-installer::form.control-group.label class="required">
                                                        @lang('installer::app.installer.index.environment-configuration.default-timezone')
                                                    </x-installer::form.control-group.label>

                                                    @php
                                                        date_default_timezone_set('UTC');

                                                        $tzlist = DateTimeZone::listIdentifiers(DateTimeZone::ALL);

                                                        $current = date_default_timezone_get();
                                                    @endphp

                                                    <x-installer::form.control-group.control
                                                        type="select"
                                                        name="timezone"
                                                        ::value="'{{ $current }}'"
                                                        rules="required"
                                                        :aria-label="trans('installer::app.installer.index.environment-configuration.default-timezone')"
                                                        :label="trans('installer::app.installer.index.environment-configuration.default-timezone')"
                                                    >
                                                        <option
                                                            value=""
                                                            disabled
                                                        >
                                                            @lang('installer::app.installer.index.environment-configuration.select-timezone')
                                                        </option>

                                                        @foreach($tzlist as $key => $value)
                                                            <option
                                                                value="{{ $value }}"
                                                                {{ $value === $current ? 'selected' : '' }}
                                                            >
                                                                {{ $value }}
                                                            </option>
                                                        @endforeach
                                                    </x-installer::form.control-group.control>

                                                    <x-installer::form.control-group.error control-name="timezone" />
                                                </x-installer::form.control-group>

                                                <!-- User's Default Locale -->
                                                <x-installer::form.control-group class="w-full">
                                                    <x-installer::form.control-group.label class="required">
                                                        @lang('installer::app.installer.index.environment-configuration.default-locale')
                                                    </x-installer::form.control-group.label>

                                                    <x-installer::form.control-group.control
                                                        type="select"
                                                        name="locale"
                                                        value="{{ app()->getLocale() }}"
                                                        rules="required"
                                                        :aria-label="trans('installer::app.installer.index.environment-configuration.default-locale')"
                                                        :label="trans('installer::app.installer.index.environment-configuration.default-locale')"
                                                    >
                                                        @foreach ($locales as $value)
                                                            <option value="{{ $value }}">
                                                                {{ Locale::getDisplayName($value, app()->getLocale()) }}
                                                            </option>
                                                        @endforeach
                                                    </x-installer::form.control-group.control>

                                                    <x-installer::form.control-group.error control-name="locale" />
                                                </x-installer::form.control-group>
                                            </div>

                                            <div class="flex shrink-0 px-6 py-4 justify-between items-center">
                                                <button
                                                    type="button"
                                                    class="inline-flex items-center px-4 py-2 rounded-lg border border-primary-700 text-primary-700 text-[14px] font-semibold cursor-pointer hover:bg-primary-50 transition-all"
                                                    @click="back"
                                                >
                                                    @lang('installer::app.installer.index.back')
                                                </button>

                                                <button
                                                    type="submit"
                                                    class="px-4 py-2 bg-primary-700 border border-primary-700 rounded-lg text-white text-[14px] font-semibold cursor-pointer hover:opacity-90"
                                                    tabindex="0"
                                                >
                                                    @lang('installer::app.installer.index.continue')
                                                </button>
                                            </div>
                                        </form>
                                    </x-installer::form>
                                </div>

                                <!-- Add-ons + Sample Data -->
                                <div
                                    class="flex min-h-0 flex-col w-full bg-white rounded-xl shadow-step-card border border-gray-200"
                                    v-if="currentStep == 'addOns'"
                                >
                                    <div class="flex shrink-0 justify-between items-center gap-2.5 px-6 py-4 border-b border-gray-200">
                                        <p class="text-[18px] text-gray-800 font-bold">
                                            @lang('installer::app.installer.index.add-ons.title')
                                        </p>
                                    </div>

                                    <div class="relative min-h-0 overflow-y-auto [&>*]:shrink-0 flex flex-col gap-5 px-6 py-6 border-b border-gray-200 max-h-[484px]">
                                        <p
                                            class="text-[14px] text-gray-600 !leading-normal"
                                            v-if="hasOptionalPackages"
                                        >
                                            @lang('installer::app.installer.index.add-ons.info')
                                        </p>

                                        <div class="grid gap-3" v-if="hasOptionalPackages">
                                            <label
                                                v-for="(pkg, key) in optionalPackages"
                                                :key="key"
                                                class="flex items-start gap-3 p-4 rounded-xl border cursor-pointer select-none transition-all"
                                                :class="selectedPackages.includes(key)
                                                    ? 'border-primary-700 bg-primary-50 ring-1 ring-primary-700'
                                                    : 'border-gray-200 hover:border-primary-300'"
                                            >
                                                <input
                                                    type="checkbox"
                                                    class="mt-1 h-4 w-4 accent-primary-700 cursor-pointer"
                                                    :value="key"
                                                    :checked="selectedPackages.includes(key)"
                                                    @change="togglePackage(key)"
                                                />

                                                <span
                                                    class="flex items-center justify-center w-10 h-10 rounded-lg bg-primary-100 text-primary-700 shrink-0"
                                                    v-html="addOnIcons[key]"
                                                ></span>

                                                <span class="min-w-0">
                                                    <span class="block text-[14px] font-bold text-gray-800">
                                                        @{{ addOnLabels[key] }}
                                                    </span>

                                                    <span class="block text-[13px] text-gray-600 !leading-normal mt-0.5">
                                                        @{{ addOnDescriptions[key] }}
                                                    </span>
                                                </span>
                                            </label>
                                        </div>

                                        <div
                                            class="grid gap-1.5 pt-2"
                                            :class="hasOptionalPackages ? 'border-t border-gray-100' : ''"
                                        >
                                            <p class="text-[14px] font-bold text-gray-800 mt-3">
                                                @lang('installer::app.installer.index.add-ons.sample-data-title')
                                            </p>

                                            <p class="text-[13px] text-gray-600 !leading-normal">
                                                @lang('installer::app.installer.index.add-ons.sample-data-info')
                                            </p>

                                            <label class="flex items-center gap-2.5 mt-2 cursor-pointer select-none">
                                                <input
                                                    type="checkbox"
                                                    class="h-4 w-4 accent-primary-700 cursor-pointer"
                                                    :checked="seedSampleData"
                                                    @change="seedSampleData = $event.target.checked"
                                                />

                                                <span class="text-[14px] font-semibold text-gray-700">
                                                    @lang('installer::app.installer.index.add-ons.sample-data-label')
                                                </span>
                                            </label>

                                            <p
                                                class="text-[12px] text-gray-600 mt-1"
                                                v-if="seedSampleDataMessage"
                                            >
                                                @{{ seedSampleDataMessage }}
                                            </p>
                                        </div>
                                    </div>

                                    <div class="flex shrink-0 px-6 py-4 justify-between items-center">
                                        <button
                                            type="button"
                                            class="inline-flex items-center px-4 py-2 rounded-lg border border-primary-700 text-primary-700 text-[14px] font-semibold cursor-pointer hover:bg-primary-50 transition-all"
                                            @click="back"
                                        >
                                            @lang('installer::app.installer.index.back')
                                        </button>

                                        <button
                                            type="button"
                                            class="px-4 py-2 bg-primary-700 border border-primary-700 rounded-lg text-white text-[14px] font-semibold cursor-pointer hover:opacity-90"
                                            tabindex="0"
                                            @click="nextForm"
                                        >
                                            @lang('installer::app.installer.index.continue')
                                        </button>
                                    </div>
                                </div>

                                <!-- Ready For Installation -->
                                <div
                                    class="flex min-h-0 flex-col w-full bg-white rounded-xl shadow-step-card border border-gray-200"
                                    v-if="currentStep == 'readyForInstallation'"
                                >
                                    <x-installer::form
                                        v-slot="{ meta, errors, handleSubmit }"
                                        as="div"
                                        class="flex min-h-0 flex-col"
                                        ref="readyForInstallation"
                                    >
                                        <form class="flex min-h-0 flex-col"
                                            @submit.prevent="handleSubmit($event, FormSubmit)"
                                            enctype="multipart/form-data"
                                        >
                                            <div class="flex shrink-0 justify-between items-center gap-2.5 px-6 py-4 border-b border-gray-200">
                                                <p class="text-[18px] text-gray-800 font-bold">
                                                    @lang('installer::app.installer.index.ready-for-installation.install')
                                                </p>
                                            </div>

                                            <div class="relative min-h-0 overflow-y-auto [&>*]:shrink-0 flex flex-col gap-[15px] px-6 py-6 border-b border-gray-200">
                                                <p class="text-[16px] text-gray-800 font-semibold">
                                                    @lang('installer::app.installer.index.ready-for-installation.install-info')
                                                </p>

                                                <div class="grid gap-2.5">
                                                    <label class="text-[14px] text-gray-600">
                                                        @lang('installer::app.installer.index.ready-for-installation.install-info-button')
                                                    </label>

                                                    <div class="grid gap-3">
                                                        <div class="flex gap-1.5 items-center text-[14px] text-gray-600">
                                                            <span class="icon-right text-[20px] text-primary-700"></span>

                                                            <p>@lang('installer::app.installer.index.ready-for-installation.create-databsae-table')</p>
                                                        </div>

                                                        <div class="flex gap-1.5 items-center text-[14px] text-gray-600">
                                                            <span class="icon-right text-[20px] text-primary-700"></span>

                                                            <p>@lang('installer::app.installer.index.ready-for-installation.populate-database-table')</p>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>

                                            <div class="flex shrink-0 px-6 py-4 justify-between items-center">
                                                <button
                                                    type="button"
                                                    class="inline-flex items-center px-4 py-2 rounded-lg border border-primary-700 text-primary-700 text-[14px] font-semibold cursor-pointer hover:bg-primary-50 transition-all"
                                                    @click="back"
                                                >
                                                    @lang('installer::app.installer.index.back')
                                                </button>

                                                <button
                                                    type="submit"
                                                    class="px-4 py-2 bg-primary-700 border border-primary-700 rounded-lg text-white text-[14px] font-semibold cursor-pointer hover:opacity-90"
                                                >
                                                    @lang('installer::app.installer.index.ready-for-installation.start-installation')
                                                </button>
                                            </div>
                                        </form>
                                    </x-installer::form>
                                </div>

                                <!-- Installation Completed -->
                                <div
                                    class="flex min-h-0 flex-col w-full bg-white rounded-xl shadow-step-card border border-gray-200"
                                    v-if="currentStep == 'installationCompleted'"
                                >
                                    <div class="flex shrink-0 justify-between items-center gap-2.5 px-6 py-4 border-b border-gray-200">
                                        <p class="text-[18px] text-gray-800 font-bold">
                                            @lang('installer::app.installer.index.installation-completed.title')
                                        </p>
                                    </div>

                                    <div class="relative min-h-0 overflow-y-auto [&>*]:shrink-0 flex flex-col gap-5 px-6 py-6 border-b border-gray-200 max-h-[520px]">
                                        <div class="flex flex-col gap-4">
                                            <div class="flex items-center justify-center rounded-full bg-green-100 w-12 h-12">
                                                <span class="icon-tick text-[24px] text-green-600 font-semibold"></span>
                                            </div>

                                            <div class="grid gap-2.5">
                                                <p class="text-[18px] text-gray-800 font-bold">
                                                    @lang('installer::app.installer.index.installation-completed.title')
                                                </p>

                                                <p class="text-[14px] text-gray-600">
                                                    @lang('installer::app.installer.index.installation-completed.title-info')
                                                </p>

                                                <div class="flex gap-4 items-center">
                                                    <a
                                                        href="{{ URL('/admin/login')}}"
                                                        class="px-4 py-2 bg-primary-700 border border-primary-700 rounded-lg text-white text-[14px] font-semibold cursor-pointer hover:opacity-90"
                                                    >
                                                        @lang('installer::app.installer.index.installation-completed.admin-panel')
                                                    </a>
                                                </div>
                                            </div>
                                        </div>

                                        <!-- Selected add-ons (installed during setup) -->
                                        <div
                                            class="grid gap-2 pt-4 border-t border-gray-100"
                                            v-if="selectedPackages.length"
                                        >
                                            <p class="text-[15px] font-bold text-gray-800">
                                                @lang('installer::app.installer.index.installation-completed.add-ons-title')
                                            </p>

                                            <p class="text-[13px] text-gray-600 !leading-normal">
                                                @lang('installer::app.installer.index.installation-completed.add-ons-info')
                                            </p>

                                            <ul class="grid gap-1 mt-1">
                                                <li
                                                    v-for="key in selectedPackages"
                                                    :key="key"
                                                    class="flex items-center gap-2 text-[13px] font-semibold text-gray-700"
                                                >
                                                    <span class="icon-tick text-[18px] text-green-600"></span>

                                                    @{{ addOnLabels[key] }}
                                                </li>
                                            </ul>
                                        </div>
                                    </div>

                                    <div class="flex shrink-0 px-6 py-4 justify-between items-center">
                                        <a
                                            href="https://unopim.com/extensions"
                                            class="px-4 py-2 bg-white border border-primary-700 rounded-lg text-primary-700 text-[14px] font-semibold cursor-pointer hover:opacity-90"
                                        >
                                            @lang('installer::app.installer.index.installation-completed.explore-unopim-extensions')
                                        </a>
                                    </div>
                                </div>
                            </main>
                        </div>
                    </div>

                    <!-- Centered footer (like the admin login page) -->
                    <footer class="w-full px-6 py-2 lg:py-6 text-center text-[13px] text-gray-600 font-medium flex flex-col items-center">
                        <div>
                            @lang('installer::app.installer.index.powered-by', [
                                'unopim' => '<a class="text-primary-700 hover:underline" href="https://unopim.com/" target="_blank" rel="noopener">UnoPim</a>',
                            ])
                        </div>

                        <div>
                            @lang('installer::app.installer.index.open-source-project-by', [
                                'webkul' => '<a class="text-primary-700 hover:underline" href="https://webkul.com/" target="_blank" rel="noopener">Webkul</a>',
                            ])
                        </div>
                    </footer>
                </div>
            </script>

            <script type="module">
                app.component('v-server-requirements', {
                    template: '#v-server-requirements-template',

                    props: {
                        optionalPackages: {
                            type: Object,
                            default: () => ({}),
                        },

                        cloudHostingUrl: {
                            type: String,
                            default: '',
                        },
                    },

                    data() {
                        return {
                            step: '',

                            currentStep: 'start',

                            envConfigData: {},
                            databaseCredentialsComplete: @js($environmentSummary['credentials_complete']),
                            databaseError: @js($environmentSummary['credentials_complete'] ? '' : trans('installer::app.installer.index.environment-configuration.database-required')),
                            checkingDatabase: false,

                            searchStatus: '',
                            searchError: '',
                            enableElasticsearch: @json((bool) config('elasticsearch.enabled')),

                            installStage: '',

                            revealed: {},

                            seedSampleData: false,

                            seedSampleDataMessage: '',

                            terminalLines: [],

                            installing: false,

                            adminParams: {},

                            selectedPackages: [],

                            addOnIcons: @json($addOnIcons),

                            addOnLabels: {
                                dam: "@lang('installer::app.installer.index.add-ons.packages.dam.label')",
                            },

                            addOnDescriptions: {
                                dam: "@lang('installer::app.installer.index.add-ons.packages.dam.description')",
                            },

                            locales: {
                                allowed: [],
                            },

                            currencies: {
                                allowed: [],
                            },

                            steps: @json(array_keys($stepperItems)),
                        }
                    },

                    watch: {
                        shouldTestElasticsearch(selected) {
                            if (selected) {
                                this.checkElasticsearch();
                            }
                        },
                    },

                    computed: {
                        activeStepIndex() {
                            const step = this.currentStep === 'installProgress' ? 'readyForInstallation' : this.currentStep;

                            return this.steps.indexOf(step);
                        },


                        shouldTestElasticsearch() {
                            return this.currentStep === 'envConfiguration' && this.enableElasticsearch;
                        },


                        hasOptionalPackages() {
                            return Object.keys(this.optionalPackages || {}).length > 0;
                        },
                    },

                    mounted() {
                        this.preventUnload = (event) => {
                            if (this.currentStep !== 'start') {
                                event.preventDefault();
                            }
                        };

                        window.addEventListener('beforeunload', this.preventUnload);
                    },

                    methods: {
                        togglePackage(key) {
                            const index = this.selectedPackages.indexOf(key);

                            if (index === -1) {
                                this.selectedPackages.push(key);
                            } else {
                                this.selectedPackages.splice(index, 1);
                            }
                        },

                        FormSubmit(params, { setErrors }) {
                            const stepActions = {
                                // Collect admin credentials, then advance to add-ons (admin is created later).
                                createAdmin: () => {
                                    this.adminParams = params;

                                    this.currentStep = 'addOns';
                                },

                                // Final step: run the whole install in order.
                                readyForInstallation: (setErrors) => {
                                    this.currentStep = 'installProgress';

                                    this.runInstall(setErrors);
                                },
                            };

                            const index = this.steps.find(step => step === this.currentStep);

                            if (stepActions[index]) {
                                stepActions[index](setErrors);
                            }
                        },

                        nextForm(params) {
                            const stepActions = {
                                start: () => {
                                    this.currentStep = 'systemRequirements';
                                },

                                systemRequirements: () => {
                                    this.currentStep = 'envDatabase';
                                },

                                envDatabase: () => {
                                    this.currentStep = 'envConfiguration';
                                },

                                // Collect environment config (app + locales/currencies + ES), then advance.
                                envConfiguration: () => {
                                    if (this.enableElasticsearch && this.searchStatus !== 'connected') {
                                        return;
                                    }


                                    this.envConfigData = { ...params };

                                    this.currentStep = 'createAdmin';
                                },

                                // Add-on selection captured via v-model; advance to the install step.
                                addOns: () => {
                                    this.currentStep = 'readyForInstallation';
                                },
                            };

                            const index = this.steps.find(step => step === this.currentStep);

                            if (stepActions[index]) {
                                stepActions[index]();
                            }
                        },

                        pushAllowedCurrency() {
                            const currencyName = event.target.name;

                            const index = this.currencies.allowed.indexOf(currencyName);

                            if (index === -1) {
                                this.currencies.allowed.push(currencyName);
                            } else {
                                this.currencies.allowed.splice(index, 1);
                            }
                        },

                        pushAllowedLocales() {
                            const localeName = event.target.name;

                            if (! Array.isArray(this.locales.allowed)) {
                            this.locales.allowed = [];
                            }

                            const index = this.locales.allowed.indexOf(localeName);

                            if (index === -1) {
                                this.locales.allowed.push(localeName);
                            } else {
                                this.locales.allowed.splice(index, 1);
                            }
                        },

                        pushTerminalLine(line) {
                            this.terminalLines.push(line);

                            this.$nextTick(() => {
                                const el = this.$refs.terminal;

                                if (el) {
                                    el.scrollTop = el.scrollHeight;
                                }
                            });
                        },

                        connectionErrorMessage(response, fallback) {
                            const message = response?.status === 429 ? response.data?.message : response?.data?.error;

                            return message || fallback;
                        },

                        async checkElasticsearch() {
                            if (this.searchStatus === 'checking') {
                                return;
                            }

                            this.searchStatus = 'checking';

                            try {
                                await this.$axios.post(this.resolveInstallerUrl("{{ route('installer.check_elasticsearch', [], false) }}"));
                                this.searchStatus = 'connected';
                            } catch (error) {
                                this.searchError = this.connectionErrorMessage(
                                    error.response,
                                    @js(trans('installer::app.installer.index.environment-configuration.search-failed'))
                                );
                                this.searchStatus = 'failed';
                            }
                        },

                        async checkDatabase() {
                            this.checkingDatabase = true;
                            this.databaseError = '';

                            try {
                                await this.$axios.post(this.resolveInstallerUrl("{{ route('installer.check_database', [], false) }}"));

                                if (this.currentStep === 'envDatabase') {
                                    this.nextForm();
                                }
                            } catch (error) {
                                this.databaseError = this.connectionErrorMessage(
                                    error.response,
                                    @js(trans('installer::app.installer.index.environment-configuration.database-unavailable'))
                                );
                            } finally {
                                this.checkingDatabase = false;
                            }
                        },

                        resolveInstallerUrl(routeUrl) {
                            const marker = '/install';

                            const base = window.location.pathname.slice(0, window.location.pathname.lastIndexOf(marker));

                            return base + routeUrl.slice(routeUrl.lastIndexOf(marker));
                        },

                        runInstall(setErrors) {
                            this.currentStep = 'installProgress';

                            this.installing = true;

                            this.terminalLines = [];

                            const preparePayload = {
                                ...this.envConfigData,
                                allowed_locales: this.locales.allowed,
                                allowed_currencies: this.currencies.allowed,
                                admin: this.adminParams,
                                sample: this.seedSampleData,
                                enable_elasticsearch: this.enableElasticsearch,
                                packages: this.selectedPackages,
                            };

                            this.installStage = 'environment';

                            this.$axios.post(this.resolveInstallerUrl("{{ route('installer.env_file_setup', [], false) }}"), {})
                                .then(() => {
                                    this.installStage = 'prepare';

                                    return this.$axios.post(this.resolveInstallerUrl("{{ route('installer.prepare', [], false) }}"), preparePayload);
                                })
                                .then(() => {
                                    this.startStream();
                                })
                                .catch(error => {
                                    const data = (error.response && error.response.data) || {};
                                    const status = error.response && error.response.status;

                                    console.error('[installer] stage=' + this.installStage, status, error);

                                    if (status == 419) {
                                        window.location.reload();

                                        return;
                                    }

                                    const detail = data.error || data.message || (typeof data === 'string' ? data : '') || (error && error.message) || ('HTTP ' + (status || 'error'));

                                    this.installing = false;

                                    alert('Installation failed at the ' + this.installStage + ' step: ' + detail);

                                    this.currentStep = ['envDatabase', 'envConfiguration'].includes(data.step) ? data.step : 'readyForInstallation';

                                    if (data.errors && setErrors) {
                                        setErrors(data.errors);
                                    }
                                });
                        },

                        startStream() {
                            const source = new EventSource(this.resolveInstallerUrl("{{ route('installer.process', [], false) }}"));

                            source.onmessage = (event) => {
                                try {
                                    const payload = JSON.parse(event.data);

                                    if (payload && typeof payload.line === 'string') {
                                        this.pushTerminalLine(payload.line);
                                    }
                                } catch (e) {}
                            };

                            source.addEventListener('done', (event) => {
                                source.close();

                                this.installing = false;

                                this.currentStep = 'installationCompleted';

                                let redirect = '/admin';

                                try {
                                    const payload = JSON.parse(event.data);

                                    if (payload && payload.redirect) {
                                        redirect = payload.redirect;
                                    }
                                } catch (e) {}

                                const base = window.location.pathname.slice(0, window.location.pathname.lastIndexOf('/install'));

                                setTimeout(() => {
                                    window.removeEventListener('beforeunload', this.preventUnload);

                                    window.location.href = base + redirect;
                                }, 3000);
                            });

                            source.addEventListener('install-error', (event) => {
                                let message = "@lang('installer::app.installer.index.terminal.install-failed')";

                                if (event && event.data) {
                                    try {
                                        const payload = JSON.parse(event.data);

                                        if (payload && payload.message) {
                                            message = '✗ ' + payload.message;
                                        }
                                    } catch (e) {}
                                }

                                this.pushTerminalLine(message);

                                source.close();

                                this.installing = false;
                            });

                            source.onerror = () => {
                                if (source.readyState === EventSource.CLOSED) {
                                    return;
                                }

                                this.pushTerminalLine("@lang('installer::app.installer.index.terminal.stream-interrupted')");

                                source.close();

                                this.installing = false;
                            };
                        },

                        runSampleDataSeeder() {
                            this.seedSampleDataMessage = "@lang('installer::app.installer.index.create-administrator.seeding-sample-data')";

                            this.$axios.post(this.resolveInstallerUrl("{{ route('installer.seed_sample_data', [], false) }}"))
                                .then(() => {
                                    this.seedSampleDataMessage = '';
                                    this.currentStep = 'installationCompleted';
                                })
                                .catch(error => {
                                    this.seedSampleDataMessage = (error.response && error.response.data && error.response.data.error)
                                        ? error.response.data.error
                                        : "@lang('installer::app.installer.index.create-administrator.seed-sample-data-failed')";
                                    this.currentStep = 'installationCompleted';
                                });
                        },

                        setLocale(params) {
                            const newLocale = params.locale;
                            const url = new URL(window.location.href);

                            if (! url.searchParams.has('locale')) {
                                url.searchParams.set('locale', newLocale);
                                window.location.href = url.toString();
                            }
                        },

                        back() {
                            let index = this.steps.indexOf(this.currentStep);

                            if (index > 0) {
                                this.currentStep = this.steps[index - 1];
                            }
                        }
                    },
                });
            </script>
        @endPushOnce

        @stack('scripts')
    </body>
</html>
