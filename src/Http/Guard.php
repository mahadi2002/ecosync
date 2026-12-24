<?php
declare(strict_types=1);

namespace App\Http;

use App\Database;
use App\Exceptions\ForbiddenException;
use App\Exceptions\UnauthorizedException;
use App\Models\User;
use App\Repositories\UserRepository;
use App\Services\SpaceScope;

/** Access checks for the top of every API file (NFR-01). */
final class Guard
{
    public static function method(string ...$allowed): void
    {
        if (!in_array(Request::method(), $allowed, true)) {
            header('Allow: ' . implode(', ', $allowed));
            Response::error(405, 'Method not allowed');
        }
    }

    /** 401 unless an ACTIVE user is logged in. */
    public static function requireLogin(): User
    {
        $user = self::currentUser();
        if ($user === null) {
            // A tab with an old session gets a new, empty one here. Its cookie could arrive after a sign-in
            // in another tab and replace it, which signed people out at once. A refusal needs no cookie.
            if (!headers_sent()) {
                header_remove('Set-Cookie');
            }
            throw new UnauthorizedException();
        }
        return $user;
    }

    /** The logged-in user, or null. */
    public static function currentUser(): ?User
    {
        $id = Session::userId();
        if ($id === null) {
            return null;
        }
        // Read from the database on every request, so deactivating an account
        // locks it out at once and not at its next login. A changed password does the
        // same for sessions opened with the old one (SCRUM-108).
        $user = (new UserRepository(Database::connection()))->findById($id);
        if ($user === null || !$user->isActive() || !Session::matchesPassword($user->passwordHash) || !Session::fitsRole($user) || !Session::matchesVersion($user)) {
            Session::logOut();
            return null;
        }
        // Whose answer this is: a page opened by another account must not show it (api.js).
        if (!headers_sent()) {
            header('X-Account: ' . $user->id);
        }
        return $user;
    }

    /** 403 unless the user has one of the roles. */
    public static function requireRole(User $user, string ...$roles): void
    {
        if (!in_array($user->role, $roles, true)) {
            throw new ForbiddenException();
        }
    }

    /**
     * 403 for the Super Admin and Admins on every Space endpoint (CR-002): they manage accounts and never see
     * a Space's rooms, devices, readings, rules or reports. Returns the user for chaining.
     */
    public static function requireUserAccount(User $user): User
    {
        if ($user->isAccountManager()) {
            throw new ForbiddenException('Account managers manage accounts, not Spaces. Open the Users page');
        }
        return $user;
    }

    /**
     * 403 unless the user is the building operator, the owner of the UIU Space (CR-002): the shared simulation
     * clock, the rules, sensor keys and the savings run are theirs. Returns the user's scope.
     */
    public static function requireOperator(User $user): SpaceScope
    {
        $scope = SpaceScope::of(self::requireUserAccount($user), Database::connection());
        if (!$scope->isOperator()) {
            throw new ForbiddenException('Only the building operator (the owner of the UIU Space) can do this');
        }
        return $scope;
    }

    /** 403 unless the X-CSRF-Token header matches this session. Call it on every write. */
    public static function requireCsrf(): void
    {
        $sent = (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
        // hash_equals takes the same time for any wrong token, so timing gives nothing away.
        if (!hash_equals(Session::csrfToken(), $sent)) {
            throw new ForbiddenException('Your form expired. Reload the page and try again');
        }
    }
}
