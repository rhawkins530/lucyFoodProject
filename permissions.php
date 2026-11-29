
<?php
/**
 * Permission system for the St. Lucy Food Project.
 *
 * Roles:
 * Admin          = 3
 * Team Member    = 2
 * Food Scheduler = 1
 */

const ROLE_ADMIN = 3;
const ROLE_FOOD_SCHEDULER = 2;
const ROLE_TEAM_MEMBER = 1;


/**
 * Checks whether the current user is logged in.
 *
 * @return bool
 */
function isLoggedIn() {
    return isset($_SESSION['_id']);
}


/**
 * Returns the current user's role.
 *
 * @return int
 */
function getUserRole() {
    return (int) ($_SESSION['access_level'] ?? 0);
}


/**
 * Checks whether the current user has permission
 * to perform a specific action.
 *
 * @param string $permission
 * @return bool
 */
function hasPermission($permission) {

    $role = getUserRole();

    // Admin can do everything.
    if ($role === ROLE_ADMIN) {
        return true;
    }

    // Team Member restrictions.
    if ($role === ROLE_TEAM_MEMBER) {

        $restrictedPermissions = [
            'fulfill_orders',
            'view_history',
            'approve_reject_orders',
            'create_reports',
            'category_management'
        ];

        return !in_array(
            $permission,
            $restrictedPermissions,
            true
        );
    }

    // Food Scheduler restrictions.
    if ($role === ROLE_FOOD_SCHEDULER) {

        $restrictedPermissions = [
            'create_reports',
            'category_management'
        ];

        return !in_array(
            $permission,
            $restrictedPermissions,
            true
        );
    }

    // Unknown roles have no permissions.
    return false;
}


/**
 * Requires the user to be logged in.
 * Redirects to the login page if they are not.
 */
function requireLogin() {

    if (!isLoggedIn()) {
        header("Location: login.php");
        exit;
    }
}


/**
 * Requires a specific permission.
 * Displays an error if the user is not authorized.
 *
 * @param string $permission
 */
function requirePermission($permission) {

    requireLogin();

    if (!hasPermission($permission)) {
        http_response_code(403);
        exit("You do not have permission to perform this action.");
    }
}


/**
 * Requires the user to have the Admin role.
 */
function requireAdmin() {

    requireLogin();

    if (getUserRole() !== ROLE_ADMIN) {
        http_response_code(403);
        exit("Administrator access is required.");
    }
}
