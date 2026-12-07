<?php

namespace Apex\Landlord\Http\Controllers\Landlord;

use Apex\Autentica\Core\Exceptions\GroupAdministrationException;
use Apex\Autentica\Core\Exceptions\SuspensionException;
use Apex\Autentica\Core\Models\Group;
use Apex\Autentica\Core\Services\GroupAdministration;
use Apex\Autentica\Core\Services\SuspensionService;
use Apex\Landlord\Core\Models\OperatorProfile;
use Apex\Landlord\Core\Operators\LandlordResources;
use Apex\Landlord\Core\Operators\OperatorPasswordLink;
use Apex\Landlord\Http\Controllers\Controller;
use Apex\Landlord\Http\Requests\StoreUserRequest;
use Apex\Landlord\Http\Requests\UpdateUserRequest;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Landlord operators: the central accounts that run the console, on apex-autentica.
 *
 * Access is GROUP membership (the group's permissions are edited in apex-autentica-ui).
 * Landlord Administrators is a protected group: only a member may add someone to it, and
 * autentica itself refuses to remove or suspend its last (active) member.
 *
 * Rewritten from Pando's spatie-based controller. The profile (first name, surname, contact,
 * notes, photo) lives in the package's own `operator_profiles` table, so the host's users table
 * needs nothing beyond name and email; `users.name` is kept as "First Surname".
 */
class UserController extends Controller
{
    public function __construct(private GroupAdministration $groups, private SuspensionService $suspensions) {}

    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));
        $sort = in_array($request->query('sort'), ['id', 'name', 'email'], true) ? $request->query('sort') : 'name';
        $direction = $request->query('direction') === 'desc' ? 'desc' : 'asc';
        $perPage = (int) $request->query('perPage', 10);

        $users = $this->userModel()::query()
            ->when($search, fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%")))
            ->orderBy($sort, $direction)
            ->paginate($perPage)
            ->withQueryString();

        $suspended = $this->suspensions->suspendedAmong($users->pluck('id')->all());
        $profiles = OperatorProfile::whereIn('user_id', $users->pluck('id')->map(fn ($id) => (string) $id))->get()->keyBy('user_id');

        $users->through(function (Model $u) use ($suspended, $profiles) {
            $profile = $profiles->get((string) $u->id);

            return [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'groups' => $u->getGroupNames(),
                'blocked' => in_array($u->id, $suspended, true),
                'is_admin' => $u->belongsToGroup(LandlordResources::ADMIN_GROUP),
                'avatar_url' => $profile?->avatar_path ? route('landlord.users.avatar', ['user' => $u->id, 'v' => $profile->updated_at?->timestamp]) : null,
            ] + OperatorProfile::valuesFor($u, $profile);
        });

        return Inertia::render(config('landlord.pages.operators', 'Landlord/Users/Index'), [
            'users' => $users,
            'filters' => ['search' => $search, 'sort' => $sort, 'direction' => $direction],
            'assignableGroups' => $this->assignableGroups($request->user()),
            'canAssignAdmin' => $this->isAdmin($request->user()),
            'adminGroup' => LandlordResources::ADMIN_GROUP,
            'rules' => StoreUserRequest::clientRules(),
            'avatarMaxKb' => StoreUserRequest::AVATAR_MAX_KB,
        ]);
    }

    public function store(StoreUserRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $this->guardAdminGrant($request->user(), $data['groups']);

        $user = DB::transaction(function () use ($data) {
            $user = $this->userModel()::forceCreate([
                'name' => $this->fullName($data),
                'email' => $data['email'],
                'password' => Hash::make(Str::random(40)), // unusable until they set one
            ]);
            $this->syncGroups($user, $data['groups']);

            return $user;
        });
        $this->saveProfile($user, $request);

        OperatorPasswordLink::send($user->email);

        return back()->with('success', "Operator \"{$user->name}\" was created — a set-password email was sent.");
    }

    public function update(UpdateUserRequest $request, string $user): RedirectResponse
    {
        $target = $this->find($user);
        $this->authorizeTarget($request->user(), $target);
        $data = $request->validated();
        $this->guardAdminGrant($request->user(), $data['groups']);

        try {
            DB::transaction(function () use ($target, $data) {
                $target->forceFill(['name' => $this->fullName($data), 'email' => $data['email']])->save();
                $this->syncGroups($target, $data['groups']);
            });
        } catch (GroupAdministrationException $e) {
            return back()->with('error', $e->getMessage());
        }
        $this->saveProfile($target, $request);

        return back()->with('success', "Operator \"{$target->name}\" was updated.");
    }

    public function destroy(Request $request, string $user): RedirectResponse
    {
        $target = $this->find($user);
        if ($target->getKey() === $request->user()->getKey()) {
            return back()->with('error', 'You cannot delete your own account.');
        }
        $this->authorizeTarget($request->user(), $target);

        $admins = Group::where('name', LandlordResources::ADMIN_GROUP)->first();
        if ($admins && $target->belongsToGroup($admins) && $admins->users()->count() <= 1) {
            return back()->with('error', 'You cannot delete the last '.LandlordResources::ADMIN_GROUP.' member.');
        }

        $target->delete();

        return back()->with('success', "Operator \"{$target->name}\" was deleted.");
    }

    /** Suspend or reinstate (apex-autentica account suspension: ends their sessions). */
    public function toggleBlock(Request $request, string $user): RedirectResponse
    {
        $target = $this->find($user);
        $this->authorizeTarget($request->user(), $target);

        try {
            if ($this->suspensions->isSuspended($target)) {
                $this->suspensions->reinstate($target, $request->user());

                return back()->with('success', "Operator \"{$target->name}\" was unblocked.");
            }
            $this->suspensions->suspend($target, $request->user());
        } catch (SuspensionException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Operator \"{$target->name}\" was blocked.");
    }

    public function sendPasswordReset(Request $request, string $user): RedirectResponse
    {
        $target = $this->find($user);
        $this->authorizeTarget($request->user(), $target);
        $status = OperatorPasswordLink::send($target->email);

        return $status === Password::RESET_LINK_SENT
            ? back()->with('success', "A set-password email was sent to {$target->email}.")
            : back()->with('error', __($status));
    }

    /** The operator's photo, from the (private by default) avatar disk. */
    public function avatar(string $user): StreamedResponse
    {
        $profile = OperatorProfile::where('user_id', (string) $this->find($user)->getKey())->first();
        abort_unless($profile?->avatar_path && OperatorProfile::disk()->exists($profile->avatar_path), 404);

        return OperatorProfile::disk()->response($profile->avatar_path, null, ['Cache-Control' => 'private, max-age=86400']);
    }

    // ── helpers ──────────────────────────────────────────────

    private function fullName(array $data): string
    {
        return trim($data['first_name'].' '.$data['last_name']);
    }

    /** The profile row: the validated fields, plus a new photo (the old file goes) or its removal. */
    private function saveProfile(Model $user, Request $request): void
    {
        $profile = OperatorProfile::firstOrNew(['user_id' => (string) $user->getKey()]);
        $profile->fill($request->safe()->only(OperatorProfile::FIELDS));

        $old = $profile->avatar_path;
        if ($request->hasFile('avatar')) {
            $profile->avatar_path = $request->file('avatar')->store(OperatorProfile::directory(), ['disk' => config('landlord.operators.avatar_disk', 'local')]);
        } elseif ($request->boolean('avatar_removed')) {
            $profile->avatar_path = null;
        }
        $profile->save();

        if ($old && $old !== $profile->avatar_path) {
            OperatorProfile::disk()->delete($old);
        }
    }


    /** Membership as a state: joins the named groups, leaves the rest (autentica guards the last admin). */
    private function syncGroups(Model $user, array $names): void
    {
        foreach (Group::all() as $group) {
            $want = in_array($group->name, $names, true);
            if ($want !== $user->belongsToGroup($group)) {
                $this->groups->setMembership($group, $user, $want);
            }
        }
    }

    private function assignableGroups(Model $actor): array
    {
        return Group::query()
            ->when(! $this->isAdmin($actor), fn ($q) => $q->where('name', '!=', LandlordResources::ADMIN_GROUP))
            ->orderBy('name')
            ->pluck('name')
            ->all();
    }

    private function isAdmin(Model $user): bool
    {
        return $user->belongsToGroup(LandlordResources::ADMIN_GROUP);
    }

    /** Only an administrator may act on an administrator. */
    private function authorizeTarget(Model $actor, Model $target): void
    {
        abort_if($this->isAdmin($target) && ! $this->isAdmin($actor), 403);
    }

    /** Only an administrator may grant administrator. */
    private function guardAdminGrant(Model $actor, array $groups): void
    {
        abort_if(in_array(LandlordResources::ADMIN_GROUP, $groups, true) && ! $this->isAdmin($actor), 403);
    }

    private function find(string $id): Model
    {
        return $this->userModel()::findOrFail($id);
    }

    /** @return class-string<Model> */
    private function userModel(): string
    {
        return config('auth.providers.users.model');
    }
}
