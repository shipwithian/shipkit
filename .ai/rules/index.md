# Project Rules Index

Before writing something new, such as a screen, table, business rule, or kind of file, read the rule files whose globs match it. A small change to what exists needs none: copy its neighbours, and let the checks name what you missed.

| Applies to | Rule file |
| --- | --- |
| app/Models/**, app/Exceptions/**, app/Concerns/GuardsInvariants.php, app/Concerns/GuardsPivotInvariants.php, app/Support/Eloquent/** | .ai/rules/domain.md |
| app/Actions/AccessControl/**, app/Queries/AccessControl/**, app/Mcp/Tools/AccessControl/**, app/Models/Role.php, app/Models/Permission.php, app/Models/RoleAssignment.php, app/Models/RolePermission.php, app/Models/InviteLink.php, app/Policies/RolePolicy.php, app/Policies/PermissionPolicy.php, app/Policies/InviteLinkPolicy.php | .ai/rules/features/access-control.md |
| app/Actions/Settings/**, app/Queries/Settings/**, app/Mcp/Tools/Settings/**, app/Models/User.php, app/Models/Passkey.php, app/Policies/UserPolicy.php | .ai/rules/features/settings.md |
| app/Actions/Auth/**, app/Queries/Auth/**, app/Actions/Fortify/**, app/Models/OAuthClient.php, app/Models/OAuthToken.php, app/Providers/PassportServiceProvider.php | .ai/rules/features/auth.md |
| app/Actions/AppInfo/**, app/Queries/AppInfo/**, app/Mcp/Tools/AppInfo/**, app/Http/Controllers/AppInfo/** | .ai/rules/features/app-info.md |
| app/Actions/** | .ai/rules/actions.md |
| app/Queries/** | .ai/rules/queries.md |
| app/Policies/** | .ai/rules/policies.md |
| app/Enums/** | .ai/rules/enums.md |
| app/Flags/** | .ai/rules/flags.md |
| app/Mcp/** | .ai/rules/mcp.md |
| app/Mcp/Servers/**, app/Mcp/Methods/**, app/Mcp/Support/**, app/Mcp/Concerns/**, config/mcp.php, routes/ai.php | .ai/rules/mcp-server.md |
| app/Http/Controllers/** | .ai/rules/controllers.md |
| app/Http/Requests/** | .ai/rules/requests.md |
| app/Http/Resources/**, app/Http/Props/**, app/Http/Middleware/HandleInertiaRequests.php | .ai/rules/responses.md |
| resources/js/** | .ai/rules/js.md |
| resources/js/components/{file-dropzone,form-draft,form-dialog}.tsx, and any screen with an upload, a long form, a tall dialog, or full create and edit pages | .ai/rules/js-extras.md |
| resources/js/**, resources/css/** | .ai/rules/design.md |
| database/migrations/** | .ai/rules/migrations.md |
| database/factories/** | .ai/rules/factories.md |
| database/seeders/** | .ai/rules/seeders.md |
| app/Support/Ship/**, app/Console/Commands/ShipCommand.php, app/Console/Commands/WorktreeCommand.php, and when a ship stops, CI is red, or another agent shares the folder | .ai/rules/branches.md |
| .github/**, config/shipkit.php, app/Support/Ship/**, app/Support/Review/** | .ai/rules/trunk-upkeep.md |
| routes/** | .ai/rules/routes.md |
| tests/** | .ai/rules/tests.md |
| tests/ShipKit/**, .ai/guidelines/** | .ai/rules/enforcement.md |
