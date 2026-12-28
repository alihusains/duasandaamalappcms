<?php

namespace App\Mcp\Tools;

use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;

#[Name('manage_users')]
#[Description('Manage admin users. Actions: list (search, limit), get (user_id), create (name, email, password, status, role, phone_number), update (user_id + fields to change), delete (user_id), set_status (user_id, status 1=active or 2=inactive). You cannot delete or deactivate your own account.')]
class ManageUsersTool extends Tool
{
    public function handle(Request $request): Response|ResponseFactory
    {
        $action = (string) $request->get('action', 'list');

        return match ($action) {
            'list' => $this->listUsers($request),
            'get' => $this->getUser($request),
            'create' => $this->createUser($request),
            'update' => $this->updateUser($request),
            'delete' => $this->deleteUser($request),
            'set_status' => $this->setStatus($request),
            default => Response::error('Unknown action. Use: list, get, create, update, delete, set_status.'),
        };
    }

    private function listUsers(Request $request): ResponseFactory
    {
        $data = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);

        $search = trim((string) ($data['search'] ?? ''));
        $limit = (int) ($data['limit'] ?? 50);

        $users = User::query()
            ->when($search !== '', function ($query) use ($search) {
                $like = '%'.$search.'%';
                $query->where(function ($inner) use ($like) {
                    $inner->where('name', 'like', $like)
                        ->orWhere('email', 'like', $like)
                        ->orWhere('phone_number', 'like', $like);
                });
            })
            ->orderBy('id')
            ->limit($limit)
            ->get()
            ->map(fn ($u) => $this->formatUser($u))
            ->all();

        return Response::structured(['users' => $users, 'count' => count($users)]);
    }

    private function getUser(Request $request): Response|ResponseFactory
    {
        $data = $request->validate(['user_id' => ['required', 'integer']]);
        $user = User::find($data['user_id']);

        return $user
            ? Response::structured(['user' => $this->formatUser($user)])
            : Response::error('User not found.');
    }

    private function createUser(Request $request): Response|ResponseFactory
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'phone_number' => ['nullable', 'string', 'max:30'],
            'password' => ['required', 'string', 'min:6'],
            'status' => ['nullable', 'in:1,2'],
            'role' => ['nullable', 'in:admin,editor'],
        ]);

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'phone_number' => $data['phone_number'] ?? null,
            'password' => $data['password'],
            'status' => (int) ($data['status'] ?? 1),
            'role' => $data['role'] ?? 'admin',
        ]);

        return Response::structured(['message' => 'User created.', 'user' => $this->formatUser($user)]);
    }

    private function updateUser(Request $request): Response|ResponseFactory
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer'],
            'name' => ['sometimes', 'string', 'max:255'],
            'email' => ['sometimes', 'email', 'max:255'],
            'phone_number' => ['sometimes', 'nullable', 'string', 'max:30'],
            'password' => ['sometimes', 'nullable', 'string', 'min:6'],
            'status' => ['sometimes', 'in:1,2'],
            'role' => ['sometimes', 'in:admin,editor'],
        ]);

        $user = User::find($data['user_id']);
        if (! $user) {
            return Response::error('User not found.');
        }

        if (array_key_exists('email', $data)) {
            $request->validate(['email' => [Rule::unique('users', 'email')->ignore($user->id)]]);
        }

        foreach (['name', 'email', 'role'] as $field) {
            if (array_key_exists($field, $data)) {
                $user->{$field} = $data[$field];
            }
        }
        if (array_key_exists('phone_number', $data)) {
            $user->phone_number = $data['phone_number'];
        }
        if (array_key_exists('status', $data)) {
            if ((int) $data['status'] === 2 && (int) $user->id === (int) $request->user()->id) {
                return Response::error('You cannot deactivate your own account.');
            }
            $user->status = (int) $data['status'];
        }
        if (! empty($data['password'])) {
            $user->password = $data['password'];
        }
        $user->save();

        return Response::structured(['message' => 'User updated.', 'user' => $this->formatUser($user)]);
    }

    private function deleteUser(Request $request): Response|ResponseFactory
    {
        $data = $request->validate(['user_id' => ['required', 'integer']]);
        $user = User::find($data['user_id']);
        if (! $user) {
            return Response::error('User not found.');
        }
        if ((int) $user->id === (int) $request->user()->id) {
            return Response::error('You cannot delete your own account.');
        }

        $user->tokens()->delete();
        $user->delete();

        return Response::structured(['message' => 'User deleted.', 'user_id' => (int) $data['user_id']]);
    }

    private function setStatus(Request $request): Response|ResponseFactory
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer'],
            'status' => ['required', 'in:1,2'],
        ]);

        $user = User::find($data['user_id']);
        if (! $user) {
            return Response::error('User not found.');
        }
        if ((int) $data['status'] === 2 && (int) $user->id === (int) $request->user()->id) {
            return Response::error('You cannot deactivate your own account.');
        }

        $user->status = (int) $data['status'];
        $user->save();

        return Response::structured([
            'message' => $user->status === 1 ? 'User activated.' : 'User deactivated.',
            'user' => $this->formatUser($user),
        ]);
    }

    private function formatUser(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone_number' => $user->phone_number,
            'status' => (int) $user->status,
            'role' => $user->role,
            'created_at' => (string) $user->created_at,
        ];
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'action' => $schema->string()->enum(['list', 'get', 'create', 'update', 'delete', 'set_status'])->description('Action to run.')->required(),
            'user_id' => $schema->integer()->description('User id for get, update, delete, set_status.'),
            'name' => $schema->string()->description('User full name.'),
            'email' => $schema->string()->description('User email.'),
            'phone_number' => $schema->string()->description('Phone number.'),
            'password' => $schema->string()->description('Password. Required for create, optional for update.'),
            'status' => $schema->integer()->enum([1, 2])->description('1 = active, 2 = inactive.'),
            'role' => $schema->string()->enum(['admin', 'editor'])->description('User role.'),
            'search' => $schema->string()->description('Search name, email or phone (list).'),
            'limit' => $schema->integer()->description('Max rows for list, default 50, max 200.'),
        ];
    }
}
