// Generated from app/Http/Props by `composer types:generate`. Do not edit.

export type AcceptInviteProps = {
    readonly token: string;
    readonly roleName: string;
    readonly passwordRules: string;
};
export type AiAssistantsEditProps = {
    readonly serverName: string;
    readonly mcpUrl: string;
    readonly publicMcpUrl: string;
    readonly connectedApps: ConnectedAppListItem[];
};
export type AssignablePermission = {
    readonly id: string;
    readonly name: string;
    readonly is_protected: boolean;
};
export type AssignableRole = {
    readonly id: string;
    readonly name: string;
};
export type AuthProps = {
    readonly user: AuthUser | null;
    readonly can: NavigationAbilities;
};
export type AuthUser = {
    readonly id: string;
    readonly name: string;
    readonly email: string;
    readonly email_verified_at: string | null;
    readonly is_protected: boolean;
    readonly created_at: string | null;
    readonly updated_at: string | null;
};
export type ConnectedAppListItem = {
    readonly id: string;
    readonly name: string;
    readonly approved_at: string | null;
    readonly last_used_at: string | null;
};
export type ErrorProps = {
    readonly status: number;
    readonly title: string;
    readonly description: string;
    readonly home_url: string;
    readonly app_name: string;
    readonly can_retry: boolean;
};
export type ForgotPasswordProps = {
    readonly status: string | null;
};
export type InviteLinkAbilities = {
    readonly viewUrl: boolean;
    readonly revoke: boolean;
};
export type InviteLinkListItem = {
    readonly id: string;
    readonly label: string | null;
    readonly role_name: string | null;
    readonly creator_name: string | null;
    readonly url: string | null;
    readonly uses_count: number;
    readonly max_uses: number | null;
    readonly status: string;
    readonly expires_at: string | null;
    readonly created_at: string;
    readonly can: InviteLinkAbilities;
};
export type LoginProps = {
    readonly canResetPassword: boolean;
    readonly status: string | null;
};
export type NavigationAbilities = {
    readonly viewRoles: boolean;
    readonly viewPermissions: boolean;
    readonly viewUsers: boolean;
};
export type OAuthAuthorizeProps = {
    readonly clientName: string;
    readonly scopes: OAuthScopeItem[];
    readonly accountName: string;
    readonly accountEmail: string;
    readonly redirectHost: string;
    readonly clientId: string;
    readonly state: string;
    readonly authToken: string;
    readonly csrfToken: string;
    readonly approveUrl: string;
    readonly denyUrl: string;
};
export type OAuthScopeItem = {
    readonly id: string;
    readonly description: string;
};
export type Pagination = {
    readonly current_page: number;
    readonly last_page: number;
    readonly total: number;
    readonly previous_page_url: string | null;
    readonly next_page_url: string | null;
};
export type PasskeyListItem = {
    readonly id: string;
    readonly name: string;
    readonly authenticator: string | null;
    readonly created_at: string | null;
    readonly last_used_at: string | null;
};
export type PermissionAbilities = {
    readonly update: boolean;
    readonly delete: boolean;
};
export type PermissionIndexAbilities = {
    readonly create: boolean;
};
export type PermissionIndexProps = {
    readonly permissions: PermissionListItem[];
    readonly pagination: Pagination;
    readonly can: PermissionIndexAbilities;
    readonly filters: SearchFilters;
};
export type PermissionListItem = {
    readonly id: string;
    readonly name: string;
    readonly is_protected: boolean;
    readonly roles_count: number;
    readonly users_count: number;
    readonly can: PermissionAbilities;
};
export type PersonalAccessTokenListItem = {
    readonly id: string;
    readonly name: string | null;
    readonly created_at: string | null;
    readonly last_used_at: string | null;
    readonly expires_at: string | null;
};
export type ProfileEditProps = {
    readonly mustVerifyEmail: boolean;
    readonly status: string | null;
};
export type RegisterProps = {
    readonly passwordRules: string;
};
export type ResetPasswordProps = {
    readonly email: string | null;
    readonly token: string;
    readonly passwordRules: string;
};
export type RoleAbilities = {
    readonly update: boolean;
    readonly delete: boolean;
    readonly assignPermissions: boolean;
};
export type RoleIndexAbilities = {
    readonly create: boolean;
};
export type RoleIndexProps = {
    readonly roles: RoleListItem[];
    readonly pagination: Pagination;
    readonly can: RoleIndexAbilities;
    readonly filters: SearchFilters;
};
export type RoleListItem = {
    readonly id: string;
    readonly name: string;
    readonly is_protected: boolean;
    readonly permissions_count: number;
    readonly users_count: number;
    readonly can: RoleAbilities;
};
export type RolePermissionsEditProps = {
    readonly role: RoleWithPermissionIds;
    readonly permissions: AssignablePermission[];
};
export type RoleWithPermissionIds = {
    readonly id: string;
    readonly name: string;
    readonly is_protected: boolean;
    readonly permission_ids: string[];
};
export type SearchFilters = {
    readonly search: string | null;
};
export type SecurityEditProps = {
    readonly canManageTwoFactor: boolean;
    readonly twoFactorEnabled: boolean;
    readonly requiresConfirmation: boolean;
    readonly canManagePasskeys: boolean;
    readonly passkeys: PasskeyListItem[];
    readonly passwordRules: string;
    readonly personalAccessTokens: PersonalAccessTokenListItem[];
};
export type SharedProps = {
    readonly name: string;
    readonly auth: AuthProps;
    readonly viewable: string[];
    readonly sidebarOpen: boolean;
    readonly flags: Record<string, boolean>;
};
export type UserIndexAbilities = {
    readonly create: boolean;
    readonly assignRoles: boolean;
    readonly viewInvites: boolean;
    readonly createInvites: boolean;
};
export type UserListFilters = {
    readonly search: string | null;
    readonly role: string | null;
};
export type UserRoleIndexProps = {
    readonly users: UserRoleListItem[];
    readonly pagination: Pagination;
    readonly roles: AssignableRole[];
    readonly filters: UserListFilters;
    readonly inviteLinks: InviteLinkListItem[];
    readonly can: UserIndexAbilities;
};
export type UserRoleListItem = {
    readonly id: string;
    readonly name: string;
    readonly email: string;
    readonly role_ids: string[];
};
export type VerifyEmailProps = {
    readonly status: string | null;
};
