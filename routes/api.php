<?php

use App\Http\Controllers\Admin\AdminDashboardController;
use App\Http\Controllers\Admin\BackupsController;
use App\Http\Controllers\Admin\CompaniesController;
use App\Http\Controllers\Admin\CountriesController;
use App\Http\Controllers\Admin\CurrenciesController;
use App\Http\Controllers\Admin\FontController;
use App\Http\Controllers\Admin\Modules\ModuleInstallationController;
use App\Http\Controllers\Admin\Modules\ModulesController;
use App\Http\Controllers\Admin\Settings\AiConfigurationController;
use App\Http\Controllers\Admin\Settings\DiskController;
use App\Http\Controllers\Admin\Settings\MailConfigurationController;
use App\Http\Controllers\Admin\Settings\PDFConfigurationController;
use App\Http\Controllers\Admin\Settings\SettingsController;
use App\Http\Controllers\Admin\UpdateController;
use App\Http\Controllers\Admin\UsersController;
use App\Http\Controllers\AppVersionController;
use App\Http\Controllers\Company\Address\AddressSuggestController;
use App\Http\Controllers\Company\Ai\ChatController as AiChatController;
use App\Http\Controllers\Company\Ai\ConversationController as AiConversationController;
use App\Http\Controllers\Company\Ai\GenerationController as AiGenerationController;
use App\Http\Controllers\Company\Audit\AuditLogController;
use App\Http\Controllers\Company\Auth\AuthController;
use App\Http\Controllers\Company\Auth\ForgotPasswordController;
use App\Http\Controllers\Company\Auth\InvitationRegistrationController;
use App\Http\Controllers\Company\Auth\ResetPasswordController;
use App\Http\Controllers\Company\Auth\SelfSignupController;
use App\Http\Controllers\Company\CreditNote\CreditNotesController;
use App\Http\Controllers\Company\Customer\CustomerCompaniesController;
use App\Http\Controllers\Company\Customer\CustomersController;
use App\Http\Controllers\Company\Customer\CustomerStatsController;
use App\Http\Controllers\Company\CustomField\CustomFieldsController;
use App\Http\Controllers\Company\Dashboard\DashboardController;
use App\Http\Controllers\Company\Deal\DealsController;
use App\Http\Controllers\Company\Estimate\EstimatesController;
use App\Http\Controllers\Company\Estimate\EstimateTemplatesController;
use App\Http\Controllers\Company\Events\EventsFeedController;
use App\Http\Controllers\Company\Events\WebhookDeliveriesController;
use App\Http\Controllers\Company\Events\WebhookEndpointsController;
use App\Http\Controllers\Company\ExchangeRate\ExchangeRateProviderController;
use App\Http\Controllers\Company\Expense\ExpenseCategoriesController;
use App\Http\Controllers\Company\Expense\ExpensesController;
use App\Http\Controllers\Company\Export\DocumentExportController;
use App\Http\Controllers\Company\General\BootstrapController;
use App\Http\Controllers\Company\General\ConfigController;
use App\Http\Controllers\Company\General\FormatsController;
use App\Http\Controllers\Company\General\InvitationResponseController;
use App\Http\Controllers\Company\General\NotesController;
use App\Http\Controllers\Company\General\NumberSeriesController;
use App\Http\Controllers\Company\General\SearchController;
use App\Http\Controllers\Company\General\SerialNumberController;
use App\Http\Controllers\Company\GiftVoucher\GiftVouchersController;
use App\Http\Controllers\Company\GiftVoucher\PublicGiftVoucherController;
use App\Http\Controllers\Company\Integration\IntegrationTokensController;
use App\Http\Controllers\Company\Invoice\InvoicesController;
use App\Http\Controllers\Company\Invoice\InvoiceTemplatesController;
use App\Http\Controllers\Company\Item\ItemsController;
use App\Http\Controllers\Company\Item\UnitsController;
use App\Http\Controllers\Company\Mail\EmailLogsController;
use App\Http\Controllers\Company\Members\MembersController;
use App\Http\Controllers\Company\Modules\CompanyModulesController;
use App\Http\Controllers\Company\Modules\ModuleSettingsController;
use App\Http\Controllers\Company\Payment\PaymentMethodsController;
use App\Http\Controllers\Company\Payment\PaymentsController;
use App\Http\Controllers\Company\RecurringInvoice\RecurringInvoiceController;
use App\Http\Controllers\Company\RecurringInvoice\RecurringInvoiceFrequencyController;
use App\Http\Controllers\Company\Revision\RevisionsController;
use App\Http\Controllers\Company\Role\AbilitiesController;
use App\Http\Controllers\Company\Role\RolesController;
use App\Http\Controllers\Company\Settings\CompanyAiConfigurationController;
use App\Http\Controllers\Company\Settings\CompanyController;
use App\Http\Controllers\Company\Settings\CompanyMailConfigurationController;
use App\Http\Controllers\Company\Settings\CompanySettingsController;
use App\Http\Controllers\Company\Settings\InvitationController;
use App\Http\Controllers\Company\Settings\ResendSettingsController;
use App\Http\Controllers\Company\Settings\TaxTypesController;
use App\Http\Controllers\Company\Settings\UserProfileController;
use App\Http\Controllers\CustomerPortal\Auth\ForgotPasswordController as AuthForgotPasswordController;
use App\Http\Controllers\CustomerPortal\Auth\ResetPasswordController as AuthResetPasswordController;
use App\Http\Controllers\CustomerPortal\Estimate\AcceptEstimateController as CustomerAcceptEstimateController;
use App\Http\Controllers\CustomerPortal\Estimate\EstimatesController as CustomerEstimatesController;
use App\Http\Controllers\CustomerPortal\Expense\ExpensesController as CustomerExpensesController;
use App\Http\Controllers\CustomerPortal\General\BootstrapController as CustomerBootstrapController;
use App\Http\Controllers\CustomerPortal\General\DashboardController as CustomerDashboardController;
use App\Http\Controllers\CustomerPortal\General\ProfileController as CustomerProfileController;
use App\Http\Controllers\CustomerPortal\Invoice\InvoicesController as CustomerInvoicesController;
use App\Http\Controllers\CustomerPortal\Payment\PaymentMethodController;
use App\Http\Controllers\CustomerPortal\Payment\PaymentsController as CustomerPaymentsController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\OpenApiController;
use App\Http\Controllers\Setup\AiConfigurationController as InstallerAiConfigurationController;
use App\Http\Controllers\Setup\AppDomainController;
use App\Http\Controllers\Setup\DatabaseConfigurationController;
use App\Http\Controllers\Setup\FilePermissionsController;
use App\Http\Controllers\Setup\FinishController;
use App\Http\Controllers\Setup\LanguagesController;
use App\Http\Controllers\Setup\LoginController;
use App\Http\Controllers\Setup\OnboardingWizardController;
use App\Http\Controllers\Setup\RequirementsController;
use App\Http\Controllers\Webhook\CronJobController;
use App\Http\Controllers\Webhook\ResendWebhookController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/

// ping
// ----------------------------------

Route::get('ping', function () {
    return response()->json([
        'success' => 'invoiceshelf-self-hosted',
    ]);
})->name('ping');

// Resend delivery events (Svix signature is the authentication)
Route::post('webhooks/resend/{company?}', ResendWebhookController::class)
    ->whereNumber('company')
    ->middleware('throttle:120,1')
    ->name('webhooks.resend');

// Version 1 endpoints
// --------------------------------------
Route::prefix('/v1')->group(function () {

    // App version
    // ----------------------------------

    Route::get('/app/version', AppVersionController::class);

    // Probes (no authentication, counts only)
    // ----------------------------------

    Route::get('/health', [HealthController::class, 'health'])->middleware('throttle:60,1');

    Route::get('/version', [HealthController::class, 'version'])->middleware('throttle:60,1');

    Route::get('/openapi.json', OpenApiController::class)->middleware('throttle:60,1');

    // Authentication & Password Reset
    // ----------------------------------

    Route::prefix('auth')->group(function () {
        Route::post('login', [AuthController::class, 'login'])->middleware('throttle:login');

        Route::post('logout', [AuthController::class, 'logout'])->middleware('auth:sanctum');

        // Send reset password mail
        Route::post('password/email', [ForgotPasswordController::class, 'sendResetLinkEmail'])->middleware('throttle:10,2');

        // handle reset password form process
        Route::post('reset/password', [ResetPasswordController::class, 'reset']);
    });

    // Invitation Registration (public)
    // ----------------------------------

    Route::get('/invitations/{token}/details', [InvitationRegistrationController::class, 'details']);
    Route::post('/auth/register-with-invitation', [InvitationRegistrationController::class, 'register']);

    // Gift voucher validity check for websites (public, no personal data)
    // ----------------------------------

    Route::get('/public/gift-vouchers/{code}', PublicGiftVoucherController::class)->middleware('throttle:60,1');

    // Self signup (public, closed unless SIGNUP_ENABLED)
    // ----------------------------------

    Route::get('/auth/signup/config', [SelfSignupController::class, 'config'])->middleware('throttle:60,1');
    Route::post('/auth/signup', [SelfSignupController::class, 'store'])->middleware('throttle:signup');
    Route::post('/auth/signup/resend', [SelfSignupController::class, 'resend'])->middleware('throttle:signup-resend');

    // Countries
    // ----------------------------------

    Route::get('/countries', CountriesController::class);

    // Onboarding
    // ----------------------------------

    Route::middleware(['redirect-if-installed'])->prefix('installation')->group(function () {
        Route::get('/wizard-step', [OnboardingWizardController::class, 'getStep']);

        Route::post('/wizard-step', [OnboardingWizardController::class, 'updateStep']);

        Route::post('/wizard-language', [OnboardingWizardController::class, 'saveLanguage']);

        Route::get('/languages', [LanguagesController::class, 'languages']);

        Route::get('/requirements', [RequirementsController::class, 'requirements']);

        Route::get('/permissions', [FilePermissionsController::class, 'permissions']);

        Route::post('/database/config', [DatabaseConfigurationController::class, 'saveDatabaseEnvironment']);

        Route::get('/database/config', [DatabaseConfigurationController::class, 'getDatabaseEnvironment']);

        Route::put('/set-domain', AppDomainController::class);

        Route::get('/ai/config', [InstallerAiConfigurationController::class, 'show']);
        Route::post('/ai/config', [InstallerAiConfigurationController::class, 'save']);

        Route::post('/login', LoginController::class);

        Route::post('/finish', FinishController::class);
    });

    // Super Admin
    // ----------------------------------

    Route::middleware(['auth:sanctum', 'token-scope', 'super-admin'])->prefix('super-admin')->group(function () {
        Route::get('dashboard', [AdminDashboardController::class, 'index']);
        Route::get('companies', [CompaniesController::class, 'index']);
        Route::get('companies/{company}', [CompaniesController::class, 'show']);
        Route::put('companies/{company}', [CompaniesController::class, 'update']);

        Route::get('users', [UsersController::class, 'index']);
        Route::get('users/{user}', [UsersController::class, 'show']);
        Route::put('users/{user}', [UsersController::class, 'update']);
        Route::post('users/{user}/impersonate', [UsersController::class, 'impersonate']);
    });

    // Stop impersonation - uses auth:sanctum only (the impersonated user's token, not super-admin)
    Route::middleware(['auth:sanctum', 'token-scope'])->prefix('super-admin')->group(function () {
        Route::post('stop-impersonating', [UsersController::class, 'stopImpersonating']);
    });

    Route::middleware(['auth:sanctum', 'token-scope', 'company', 'idempotent', 'conditional', 'contract'])->group(function () {
        Route::middleware(['bouncer'])->group(function () {

            // Bootstrap
            // ----------------------------------

            Route::get('/bootstrap', BootstrapController::class);

            // Invitations (user-scoped — respond to invitations)
            // ----------------------------------

            Route::get('/invitations/pending', [InvitationResponseController::class, 'pending']);
            Route::post('/invitations/{invitation:token}/accept', [InvitationResponseController::class, 'accept']);
            Route::post('/invitations/{invitation:token}/decline', [InvitationResponseController::class, 'decline']);

            // Currencies
            // ----------------------------------

            Route::prefix('/currencies')->group(function () {
                Route::get('/used', [ExchangeRateProviderController::class, 'usedCurrenciesWithoutRate']);

                Route::post('/bulk-update-exchange-rate', [ExchangeRateProviderController::class, 'bulkUpdate']);
            });

            // Dashboard
            // ----------------------------------

            Route::get('/dashboard', DashboardController::class);

            // Auth check
            // ----------------------------------

            Route::get('/auth/check', [AuthController::class, 'check']);

            // Search users
            // ----------------------------------

            Route::get('/search', SearchController::class);

            Route::get('/search/user', [SearchController::class, 'users']);

            // MISC
            // ----------------------------------

            Route::get('/config', ConfigController::class);

            Route::get('/currencies', CurrenciesController::class);

            Route::get('/timezones', [FormatsController::class, 'timezones']);

            Route::get('/date/formats', [FormatsController::class, 'dateFormats']);

            Route::get('/time/formats', [FormatsController::class, 'timeFormats']);

            Route::get('/next-number', [SerialNumberController::class, 'nextNumber']);

            Route::get('/number-placeholders', [SerialNumberController::class, 'placeholders']);

            Route::get('/current-company', [BootstrapController::class, 'currentCompany']);

            // Company Invitations (company-scoped — send invitations)
            // ----------------------------------

            Route::apiResource('company-invitations', InvitationController::class)->only(['index', 'store', 'destroy']);

            // Address suggestions (Photon / OpenStreetMap)
            // ----------------------------------

            Route::get('/address/suggest', AddressSuggestController::class)->middleware('throttle:address-suggest');

            // Customers
            // ----------------------------------

            Route::post('/customers/delete', [CustomersController::class, 'delete']);

            Route::get('customers/{customer}/stats', CustomerStatsController::class);

            Route::post('customers/{customer}/sync-company', [CustomersController::class, 'syncCompany']);

            Route::resource('customers', CustomersController::class)->except(['create', 'edit', 'destroy']);

            // Customer Companies
            // ----------------------------------

            Route::resource('customer-companies', CustomerCompaniesController::class)->except(['create', 'edit']);

            // Items
            // ----------------------------------

            Route::post('/items/delete', [ItemsController::class, 'delete']);

            Route::resource('items', ItemsController::class)->except(['create', 'edit', 'destroy']);

            Route::resource('units', UnitsController::class)->except(['create', 'edit']);

            // Invoices
            // -------------------------------------------------

            Route::get('/invoices/{invoice}/send/preview', [InvoicesController::class, 'sendPreview']);

            Route::post('/invoices/{invoice}/send', [InvoicesController::class, 'send']);

            Route::post('/invoices/{invoice}/issue', [InvoicesController::class, 'issue']);

            Route::get('/invoices/{invoice}/pdf', [InvoicesController::class, 'pdf']);

            Route::post('/invoices/{invoice}/clone', [InvoicesController::class, 'clone']);

            Route::post('/invoices/{invoice}/convert-to-estimate', [InvoicesController::class, 'convertToEstimate']);

            Route::post('/invoices/{invoice}/status', [InvoicesController::class, 'changeStatus']);

            Route::post('/invoices/delete', [InvoicesController::class, 'delete']);

            Route::get('/invoices/templates', InvoiceTemplatesController::class);

            Route::apiResource('invoices', InvoicesController::class)->except(['destroy']);

            // Revision history (read-only)
            // -------------------------------------------------

            Route::get('/invoices/{invoice}/revisions', [RevisionsController::class, 'invoice']);

            Route::get('/estimates/{estimate}/revisions', [RevisionsController::class, 'estimate']);

            Route::get('/credit-notes/{creditNote}/revisions', [RevisionsController::class, 'creditNote']);

            Route::get('/revisions/{revision}', [RevisionsController::class, 'show']);

            Route::get('/revisions/{revision}/diff', [RevisionsController::class, 'diff']);

            Route::get('/revisions/{revision}/pdf', [RevisionsController::class, 'pdf']);

            Route::get('/invoices/{invoice}/creditable', [CreditNotesController::class, 'creditable']);

            Route::post('/invoices/{invoice}/credit-notes', [CreditNotesController::class, 'store']);

            Route::get('/credit-notes', [CreditNotesController::class, 'index']);

            Route::get('/credit-notes/{creditNote}', [CreditNotesController::class, 'show']);

            Route::get('/credit-notes/{creditNote}/pdf', [CreditNotesController::class, 'pdf']);

            Route::post('/credit-notes/{creditNote}/issue', [CreditNotesController::class, 'issue']);

            // Gift vouchers
            // -------------------------------------------------

            Route::get('/gift-vouchers', [GiftVouchersController::class, 'index']);
            Route::get('/gift-vouchers/lookup/{code}', [GiftVouchersController::class, 'lookup']);
            Route::post('/gift-vouchers/redeem', [GiftVouchersController::class, 'redeem']);
            Route::post('/gift-vouchers', [GiftVouchersController::class, 'store']);
            Route::get('/gift-vouchers/{giftVoucher}', [GiftVouchersController::class, 'show']);
            Route::put('/gift-vouchers/{giftVoucher}', [GiftVouchersController::class, 'update']);
            Route::post('/gift-vouchers/{giftVoucher}/claim', [GiftVouchersController::class, 'claim']);
            Route::post('/gift-vouchers/{giftVoucher}/unclaim', [GiftVouchersController::class, 'unclaim']);
            Route::post('/gift-vouchers/{giftVoucher}/void', [GiftVouchersController::class, 'void']);
            Route::post('/gift-vouchers/{giftVoucher}/send', [GiftVouchersController::class, 'send']);
            Route::get('/gift-vouchers/{giftVoucher}/pdf', [GiftVouchersController::class, 'pdf']);

            // Audit trail and bookkeeper export (owner, read-only)
            // -------------------------------------------------

            Route::get('/audit-log', AuditLogController::class);

            Route::get('/exports/documents', DocumentExportController::class);

            // Integration tokens (owner, full-access session only)
            // -------------------------------------------------

            Route::get('/integration-tokens', [IntegrationTokensController::class, 'index']);

            Route::post('/integration-tokens', [IntegrationTokensController::class, 'store']);

            Route::delete('/integration-tokens/{id}', [IntegrationTokensController::class, 'destroy']);

            // Document number series (owner, full-access session only)
            // -------------------------------------------------

            Route::get('/number-series', [NumberSeriesController::class, 'show']);

            Route::put('/number-series', [NumberSeriesController::class, 'update']);

            // Events and webhooks (owner-only, token abilities events:read / webhooks:manage)
            // -------------------------------------------------

            Route::get('/events', EventsFeedController::class);

            Route::get('/webhook-endpoints', [WebhookEndpointsController::class, 'index']);

            Route::post('/webhook-endpoints', [WebhookEndpointsController::class, 'store']);

            Route::patch('/webhook-endpoints/{webhookEndpoint}', [WebhookEndpointsController::class, 'update']);

            Route::delete('/webhook-endpoints/{webhookEndpoint}', [WebhookEndpointsController::class, 'destroy']);

            Route::post('/webhook-endpoints/{webhookEndpoint}/rotate', [WebhookEndpointsController::class, 'rotate']);

            Route::get('/webhook-deliveries', [WebhookDeliveriesController::class, 'index']);

            Route::post('/webhook-deliveries/{webhookDelivery}/retry', [WebhookDeliveriesController::class, 'retry']);

            // Recurring Invoice
            // -------------------------------------------------

            Route::get('/recurring-invoice-frequency', RecurringInvoiceFrequencyController::class);

            Route::post('/recurring-invoices/delete', [RecurringInvoiceController::class, 'delete']);

            Route::apiResource('recurring-invoices', RecurringInvoiceController::class)->except(['destroy']);

            // Estimates
            // -------------------------------------------------

            Route::get('/estimates/{estimate}/send/preview', [EstimatesController::class, 'sendPreview']);

            Route::post('/estimates/{estimate}/send', [EstimatesController::class, 'send']);

            Route::post('/estimates/{estimate}/clone', [EstimatesController::class, 'clone']);

            Route::post('/estimates/{estimate}/status', [EstimatesController::class, 'changeStatus']);

            Route::post('/estimates/{estimate}/convert-to-invoice', [EstimatesController::class, 'convertToInvoice']);

            Route::post('/estimates/{estimate}/accept', [EstimatesController::class, 'accept']);

            Route::post('/estimates/{estimate}/issue-invoice', [EstimatesController::class, 'issueInvoice']);

            // Deal outcome (spec 07)
            Route::get('/estimates/{estimate}/lifecycle', [DealsController::class, 'lifecycle']);

            Route::post('/estimates/{estimate}/lost', [DealsController::class, 'lost']);

            Route::post('/estimates/{estimate}/assign', [DealsController::class, 'assign']);

            Route::get('/deal-lost-reasons', [DealsController::class, 'lostReasons']);

            Route::get('/deal-owners', [DealsController::class, 'owners']);

            Route::get('/estimates/templates', EstimateTemplatesController::class);

            Route::post('/estimates/delete', [EstimatesController::class, 'delete']);

            Route::apiResource('estimates', EstimatesController::class)->except(['destroy']);

            // Expenses
            // ----------------------------------

            Route::get('/expenses/{expense}/show/receipt', [ExpensesController::class, 'showReceipt']);

            Route::post('/expenses/{expense}/upload/receipts', [ExpensesController::class, 'uploadReceipt']);

            Route::post('/expenses/delete', [ExpensesController::class, 'delete']);

            Route::apiResource('expenses', ExpensesController::class)->except(['destroy']);

            Route::apiResource('categories', ExpenseCategoriesController::class);

            // Payments
            // ----------------------------------

            Route::get('/payments/{payment}/send/preview', [PaymentsController::class, 'sendPreview']);

            Route::post('/payments/{payment}/send', [PaymentsController::class, 'send']);

            Route::post('/payments/delete', [PaymentsController::class, 'delete']);

            Route::apiResource('payments', PaymentsController::class)->except(['destroy']);

            Route::apiResource('payment-methods', PaymentMethodsController::class);

            // Custom fields
            // ----------------------------------

            Route::resource('custom-fields', CustomFieldsController::class)->except(['create', 'edit']);

            // Backup & Disk
            // ----------------------------------

            Route::apiResource('backups', BackupsController::class)->except(['show', 'update']);

            Route::apiResource('/disks', DiskController::class);

            Route::get('download-backup', [BackupsController::class, 'download']);

            Route::get('/disk/drivers', [DiskController::class, 'getDiskDrivers']);
            Route::get('/disk/purposes', [DiskController::class, 'getDiskPurposes']);
            Route::put('/disk/purposes', [DiskController::class, 'updateDiskPurposes']);

            // Fonts
            // ----------------------------------

            Route::get('/fonts/status', [FontController::class, 'status']);
            Route::post('/fonts/{package}/install', [FontController::class, 'install']);

            // Exchange Rate
            // ----------------------------------

            Route::get('/currencies/{currency}/exchange-rate', [ExchangeRateProviderController::class, 'getRate']);

            Route::get('/currencies/{currency}/active-provider', [ExchangeRateProviderController::class, 'activeProvider']);

            Route::get('/used-currencies', [ExchangeRateProviderController::class, 'usedCurrencies']);

            Route::get('/supported-currencies', [ExchangeRateProviderController::class, 'supportedCurrencies']);

            Route::apiResource('exchange-rate-providers', ExchangeRateProviderController::class);

            // Settings
            // ----------------------------------

            Route::get('/me', [UserProfileController::class, 'show']);

            Route::put('/me', [UserProfileController::class, 'update']);

            Route::get('/me/settings', [UserProfileController::class, 'showSettings']);

            Route::put('/me/settings', [UserProfileController::class, 'updateSettings']);

            Route::post('/me/upload-avatar', [UserProfileController::class, 'uploadAvatar']);

            Route::put('/company', [CompanyController::class, 'updateCompany']);

            Route::post('/company/upload-logo', [CompanyController::class, 'uploadCompanyLogo']);

            Route::get('/company/settings', [CompanySettingsController::class, 'show']);

            Route::post('/company/settings', [CompanySettingsController::class, 'update']);

            Route::get('/settings', [SettingsController::class, 'show']);

            Route::post('/settings', [SettingsController::class, 'update']);

            Route::get('/company/has-transactions', [CompanySettingsController::class, 'checkTransactions']);

            // Mails
            // ----------------------------------

            Route::get('/mail/drivers', [MailConfigurationController::class, 'getMailDrivers']);

            Route::get('/mail/config', [MailConfigurationController::class, 'getMailEnvironment']);

            Route::post('/mail/config', [MailConfigurationController::class, 'saveMailEnvironment']);

            Route::post('/mail/test', [MailConfigurationController::class, 'testEmailConfig']);

            Route::get('/company/mail/config', [CompanyMailConfigurationController::class, 'getDefaultConfig']);

            Route::get('/company/mail/company-config', [CompanyMailConfigurationController::class, 'getMailConfig']);
            Route::post('/company/mail/company-config', [CompanyMailConfigurationController::class, 'saveMailConfig']);
            Route::post('/company/mail/company-test', [CompanyMailConfigurationController::class, 'testMailConfig']);

            foreach (['global' => '/mail/resend', 'company' => '/company/mail/resend'] as $scope => $prefix) {
                Route::get("{$prefix}/status", [ResendSettingsController::class, 'status'])->defaults('scope', $scope);
                Route::post("{$prefix}/domain", [ResendSettingsController::class, 'addDomain'])->defaults('scope', $scope);
                Route::post("{$prefix}/domain/verify", [ResendSettingsController::class, 'verifyDomain'])->defaults('scope', $scope);
                Route::post("{$prefix}/tracking", [ResendSettingsController::class, 'enableTracking'])->defaults('scope', $scope);
            }

            Route::get('/email-logs', [EmailLogsController::class, 'index']);

            // AI Configuration
            // ----------------------------------

            Route::get('/ai/drivers', [AiConfigurationController::class, 'getDrivers']);
            Route::get('/ai/config', [AiConfigurationController::class, 'getConfig']);
            Route::post('/ai/config', [AiConfigurationController::class, 'saveConfig']);
            Route::post('/ai/test', [AiConfigurationController::class, 'testConnection']);

            Route::get('/company/ai/config', [CompanyAiConfigurationController::class, 'getConfig']);
            Route::post('/company/ai/config', [CompanyAiConfigurationController::class, 'saveConfig']);
            Route::post('/company/ai/test', [CompanyAiConfigurationController::class, 'testConnection']);

            // AI Chat + text generation — rate-limited via the 'ai' limiter defined in RouteServiceProvider
            Route::middleware('throttle:ai')->group(function () {
                Route::post('/ai/chat', AiChatController::class);
                Route::get('/ai/conversations', [AiConversationController::class, 'index']);
                Route::get('/ai/conversations/{id}', [AiConversationController::class, 'show']);
                Route::patch('/ai/conversations/{id}', [AiConversationController::class, 'update']);
                Route::delete('/ai/conversations/{id}', [AiConversationController::class, 'destroy']);

                Route::post('/ai/generate', AiGenerationController::class);
            });

            // PDF Generation
            // ----------------------------------

            Route::get('/pdf/drivers', [PDFConfigurationController::class, 'getDrivers']);

            Route::get('/pdf/config', [PDFConfigurationController::class, 'getEnvironment']);

            Route::post('/pdf/config', [PDFConfigurationController::class, 'saveEnvironment']);

            Route::apiResource('notes', NotesController::class);

            // Tax Types
            // ----------------------------------

            Route::apiResource('tax-types', TaxTypesController::class);

            // Roles
            // ----------------------------------

            Route::get('abilities', AbilitiesController::class);

            Route::apiResource('roles', RolesController::class);
        });

        // Self Update
        // ----------------------------------
        // Disabled inside the official Docker image — containers upgrade via
        // `docker compose pull`, not the in-app updater (see EnsureNotContainerized).

        Route::middleware('not-containerized')->group(function () {
            Route::get('/check/update', [UpdateController::class, 'checkVersion']);
            Route::post('/update/download', [UpdateController::class, 'download']);
            Route::post('/update/unzip', [UpdateController::class, 'unzip']);
            Route::post('/update/copy', [UpdateController::class, 'copy']);
            Route::post('/update/delete', [UpdateController::class, 'delete']);
            Route::post('/update/clean', [UpdateController::class, 'clean']);
            Route::post('/update/migrate', [UpdateController::class, 'migrate']);
            Route::post('/update/finish', [UpdateController::class, 'finish']);
        });

        // Companies
        // -------------------------------------------------

        Route::post('companies', [CompaniesController::class, 'store']);

        Route::post('/transfer/ownership/{user}', [CompanySettingsController::class, 'transferOwnership']);

        Route::post('companies/delete', [CompaniesController::class, 'destroy']);

        Route::get('companies', [CompaniesController::class, 'userCompanies']);

        // Users
        // ----------------------------------

        Route::post('/members/delete', [MembersController::class, 'delete']);

        Route::apiResource('/members', MembersController::class)->except(['destroy']);

        // Modules
        // ----------------------------------

        Route::prefix('/modules')->group(function () {
            Route::get('/', [ModulesController::class, 'index']);
            Route::get('/check', [ModulesController::class, 'checkToken']);
            Route::get('/{module}', [ModulesController::class, 'show']);
            Route::post('/{module}/enable', [ModulesController::class, 'enable']);
            Route::post('/{module}/disable', [ModulesController::class, 'disable']);

            Route::post('/download', [ModuleInstallationController::class, 'download']);
            Route::post('/upload', [ModuleInstallationController::class, 'upload']);
            Route::post('/unzip', [ModuleInstallationController::class, 'unzip']);
            Route::post('/copy', [ModuleInstallationController::class, 'copy']);
            Route::post('/complete', [ModuleInstallationController::class, 'complete']);

            // Per-slug settings (schema-driven, per-company storage)
            Route::get('/{slug}/settings', [ModuleSettingsController::class, 'show']);
            Route::put('/{slug}/settings', [ModuleSettingsController::class, 'update']);
        });

        // Company-context Active Modules index (read-only, lists every
        // instance-activated module with a has_settings flag)
        Route::get('/company-modules', [CompanyModulesController::class, 'index']);
    });

    Route::prefix('/{company:slug}/customer')->group(function () {

        // Authentication & Password Reset
        // ----------------------------------

        Route::prefix('auth')->group(function () {

            // Send reset password mail
            Route::post('password/email', [AuthForgotPasswordController::class, 'sendResetLinkEmail']);

            // handle reset password form process
            Route::post('reset/password', [AuthResetPasswordController::class, 'reset'])->name('customer.password.reset');
        });

        // Invoices, Estimates, Payments and Expenses endpoints
        // -------------------------------------------------------

        Route::middleware(['auth:customer', 'customer-portal'])->group(function () {
            Route::get('/bootstrap', CustomerBootstrapController::class);

            Route::get('/dashboard', CustomerDashboardController::class);

            Route::get('invoices', [CustomerInvoicesController::class, 'index']);

            Route::get('invoices/{id}', [CustomerInvoicesController::class, 'show']);

            Route::post('/estimate/{estimate}/status', CustomerAcceptEstimateController::class);

            Route::get('estimates', [CustomerEstimatesController::class, 'index']);

            Route::get('estimates/{id}', [CustomerEstimatesController::class, 'show']);

            Route::get('payments', [CustomerPaymentsController::class, 'index']);

            Route::get('payments/{id}', [CustomerPaymentsController::class, 'show']);

            Route::get('/payment-method', PaymentMethodController::class);

            Route::get('expenses', [CustomerExpensesController::class, 'index']);

            Route::get('expenses/{id}', [CustomerExpensesController::class, 'show']);

            Route::post('/profile', [CustomerProfileController::class, 'updateProfile']);

            Route::get('/me', [CustomerProfileController::class, 'getUser']);

            Route::get('/countries', CountriesController::class);
        });
    });
});

Route::get('/cron', CronJobController::class)->middleware('cron-job');
