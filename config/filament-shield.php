<?php

declare(strict_types=1);
use App\Domains\Identity\Models\User;
use App\Filament\Pages\Dashboard;
use App\Filament\Resources\Bookings\BookingResource;
use App\Filament\Resources\Leads\LeadResource;
use App\Filament\Resources\PlaceClaims\PlaceClaimResource;
use App\Filament\Resources\Places\PlaceResource;
use App\Filament\Resources\Properties\PropertyResource;
use App\Filament\Resources\Providers\ProviderResource;
use App\Filament\Resources\Reviews\ReviewResource;
use App\Filament\Resources\ServiceRequests\ServiceRequestResource;
use App\Filament\Resources\UsedItems\UsedItemResource;
use App\Filament\Resources\Users\UserResource;
use App\Filament\Widgets\AvailableCraftsmen;
use App\Filament\Widgets\LeadsChart;
use App\Filament\Widgets\OverviewStats;
use App\Filament\Widgets\PendingReview;
use App\Filament\Widgets\UnansweredRequests;
use BezhanSalleh\FilamentShield\Resources\Roles\RoleResource;
use Filament\Widgets\AccountWidget;
use Filament\Widgets\FilamentInfoWidget;

return [

    /*
    |--------------------------------------------------------------------------
    | Shield Resource
    |--------------------------------------------------------------------------
    |
    | Here you may configure the built-in role management resource. You can
    | customize the URL, choose whether to show model paths, group it under
    | a cluster, and decide which permission tabs to display.
    |
    */

    'shield_resource' => [
        'slug' => 'shield/roles',
        'show_model_path' => true,
        'cluster' => null,
        'tabs' => [
            'pages' => true,
            'widgets' => false,
            'resources' => true,
            'custom_permissions' => true,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Multi-Tenancy
    |--------------------------------------------------------------------------
    |
    | When your application supports teams, Shield will automatically detect
    | and configure the tenant model during setup. This enables tenant-scoped
    | roles and permissions throughout your application.
    |
    */

    'tenant_model' => null,

    /*
    |--------------------------------------------------------------------------
    | User Model
    |--------------------------------------------------------------------------
    |
    | This value contains the class name of your user model. This model will
    | be used for role assignments and must implement the HasRoles trait
    | provided by the Spatie\Permission package.
    |
    */

    'auth_provider_model' => User::class,

    /*
    |--------------------------------------------------------------------------
    | Super Admin
    |--------------------------------------------------------------------------
    |
    | Here you may define a super admin that has unrestricted access to your
    | application. You can choose to implement this via Laravel's gate system
    | or as a traditional role with all permissions explicitly assigned.
    |
    */

    'super_admin' => [
        'enabled' => true,
        'name' => 'super_admin',
        // Every permission is given explicitly (SyncAdminRoles): a gate shortcut would also
        // grant abilities outside the panel, through the API (DECISIONS 86).
        'define_via_gate' => false,
        'intercept_gate' => 'before',
    ],

    /*
    |--------------------------------------------------------------------------
    | Panel User
    |--------------------------------------------------------------------------
    |
    | When enabled, Shield will create a basic panel user role that can be
    | assigned to users who should have access to your Filament panels but
    | don't need any specific permissions beyond basic authentication.
    |
    */

    'panel_user' => [
        'enabled' => false,
        'name' => 'panel_user',
    ],

    /*
    |--------------------------------------------------------------------------
    | Permission Builder
    |--------------------------------------------------------------------------
    |
    | You can customize how permission keys are generated to match your
    | preferred naming convention and organizational standards. Shield uses
    | these settings when creating permission names from your resources.
    |
    | Supported formats: snake, kebab, pascal, camel, upper_snake, lower_snake
    |
    | Note: The separator must not conflict with the case format's own
    | delimiter. For example, `_` cannot be used with snake/lower_snake/
    | upper_snake, and `-` cannot be used with kebab.
    |
    | When `format_custom_permission_keys` is true (default), custom
    | permissions defined below will have their keys formatted according to
    | the case setting. If your custom permissions come from external sources
    | (e.g. Terraform, Keycloak) and must remain unchanged, set this to false.
    | When using the separator in custom permission definitions, each segment
    | will be formatted independently (e.g. 'view:system_log' with pascal
    | case becomes 'View:SystemLog').
    |
    */

    'permissions' => [
        'separator' => ':',
        'case' => 'pascal',
        'generate' => true,
        'format_custom_permission_keys' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Policies
    |--------------------------------------------------------------------------
    |
    | Shield can automatically generate Laravel policies for your resources.
    | Generated policies mirror each model's location: models under
    | app/Models map into the path below (keeping their nesting), models in
    | any other "Models" directory get a sibling "Policies" directory, and
    | vendor models fall back to the path below. When merge is enabled, the
    | methods below will be combined with any resource-specific methods you
    | define in the resources section.
    |
    */

    'policies' => [
        'path' => app_path('Policies'),
        // Our policies are written by hand, one per model, beside the resident rules
        // (DECISIONS 86); Shield only names the permissions they check.
        'merge' => false,
        'generate' => false,
        'methods' => ['viewAny', 'view', 'create', 'update', 'reorder'],
        'single_parameter_methods' => [
            'viewAny',
            'create',
            'deleteAny',
            'forceDeleteAny',
            'restoreAny',
            'reorder',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Localization
    |--------------------------------------------------------------------------
    |
    | Shield supports multiple languages out of the box. When enabled, you
    | can provide translated labels for permissions to create a more
    | localized experience for your international users.
    |
    */

    'localization' => [
        'enabled' => false,
        'key' => 'filament-shield::filament-shield.resource_permission_prefixes_labels',
    ],

    /*
    |--------------------------------------------------------------------------
    | Resources
    |--------------------------------------------------------------------------
    |
    | Here you can fine-tune permissions for specific Filament resources.
    | Use the 'manage' array to override the default policy methods for
    | individual resources, giving you granular control over permissions.
    |
    */

    'resources' => [
        'subject' => 'model',
        'manage' => [
            RoleResource::class => ['viewAny', 'view', 'create', 'update', 'delete'],
            UserResource::class => ['viewAny', 'view', 'suspend', 'reactivate', 'updateRoles', 'revealPhone', 'confirmPhone'],
            PropertyResource::class => ['viewAny', 'view', 'create', 'approve', 'reject', 'markBrokered', 'revealOwnerPhone'],
            ProviderResource::class => ['viewAny', 'view', 'approve', 'reject', 'verify'],
            PlaceResource::class => ['viewAny', 'view', 'create', 'update', 'approve', 'reject'],
            PlaceClaimResource::class => ['viewAny', 'view', 'decide'],
            UsedItemResource::class => ['viewAny', 'view', 'approve', 'reject'],
            ServiceRequestResource::class => ['viewAny', 'view', 'close', 'rematch', 'answerAsPlatform', 'viewRealEstate'],
            BookingResource::class => ['viewAny', 'view', 'viewBrokered', 'runBrokered', 'revealResidentPhone'],
            LeadResource::class => ['viewAny'],
            ReviewResource::class => ['viewAny', 'hide'],
        ],
        'exclude' => [
            //
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Pages
    |--------------------------------------------------------------------------
    |
    | Most Filament pages only require view permissions. Pages listed in the
    | exclude array will be skipped during permission generation and won't
    | appear in your role management interface.
    |
    */

    'pages' => [
        'subject' => 'class',
        'prefix' => 'view',
        'exclude' => [
            Dashboard::class,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Widgets
    |--------------------------------------------------------------------------
    |
    | Like pages, widgets typically only need view permissions. Add widgets
    | to the exclude array if you don't want them to appear in your role
    | management interface.
    |
    */

    'widgets' => [
        'subject' => 'class',
        'prefix' => 'view',
        'exclude' => [
            AccountWidget::class,
            FilamentInfoWidget::class,
            // The dashboard's widgets are for every admin; PendingReview shows to those who review.
            OverviewStats::class,
            PendingReview::class,
            // Shows to the admins who may run a request's matching again.
            UnansweredRequests::class,
            // Shows to the admins who may read the leads.
            LeadsChart::class,
            // Shows to the admins who read المستعجل.
            AvailableCraftsmen::class,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Custom Permissions
    |--------------------------------------------------------------------------
    |
    | Sometimes you need permissions that don't map to resources, pages, or
    | widgets. Define any custom permissions here and they'll be available
    | when editing roles in your application.
    |
    | Keys are formatted per the Permission Builder settings above; set
    | permissions.format_custom_permission_keys to false to use them as-is.
    |
    */

    // Permissions no resource or page carries yet (App\Domains\Identity\Support\AdminPermissions).
    'custom_permissions' => [
        'ViewDocuments:PropertyAgreement' => 'View the documents of brokerage agreements',
        // Agreements are a relation manager on a property's page, not a resource of their own.
        'ViewAny:PropertyAgreement' => 'List the brokerage agreements of a property',
        'View:PropertyAgreement' => 'Open a brokerage agreement',
        'Create:PropertyAgreement' => 'Record a brokerage agreement (the property becomes brokered)',
    ],

    /*
    |--------------------------------------------------------------------------
    | Entity Discovery
    |--------------------------------------------------------------------------
    |
    | By default, Shield only looks for entities in your default Filament
    | panel. Enable these options if you're using multiple panels and want
    | Shield to discover entities across all of them.
    |
    */

    'discovery' => [
        'discover_all_resources' => false,
        'discover_all_widgets' => false,
        'discover_all_pages' => false,
    ],

    /*
    |--------------------------------------------------------------------------
    | Role Policy
    |--------------------------------------------------------------------------
    |
    | Shield can automatically register a policy for role management itself.
    | This lets you control who can manage roles using Laravel's built-in
    | authorization system. Requires a RolePolicy class in your app.
    |
    */

    // Registered by IdentityServiceProvider: App\Domains\Identity\Policies\RolePolicy.
    'register_role_policy' => false,

];
