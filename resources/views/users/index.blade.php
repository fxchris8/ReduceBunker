@extends('layouts.app')

@section('title', 'User Management')

@section('content')
<x-page-card title="User Management" subtitle="Pengelolaan hak akses pengguna aplikasi">
    <x-flash-alerts class="mb-4" />

    <div class="overflow-x-auto overflow-y-auto max-h-[80vh] rounded-lg border border-gray-200">
        <table class="w-full text-sm text-left">
            <thead class="bg-gray-100 text-gray-700 sticky top-0 z-10 border-b border-gray-200">
                <tr>
                    <th scope="col" class="px-4 py-3 uppercase tracking-wide text-xs font-semibold">Name</th>
                    <th scope="col" class="px-4 py-3 uppercase tracking-wide text-xs font-semibold">Username</th>
                    <th scope="col" class="px-4 py-3 uppercase tracking-wide text-xs font-semibold">Current Role</th>
                    <th scope="col" class="px-4 py-3 uppercase tracking-wide text-xs font-semibold">Action</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200 bg-white">
                @forelse($users as $user)
                    <tr class="odd:bg-white even:bg-gray-50 hover:bg-brand-50/50 transition-colors">
                        <td class="px-4 py-3 font-semibold text-gray-900">{{ $user->name }}</td>
                        <td class="px-4 py-3 text-gray-700">{{ $user->username }}</td>
                        <td class="px-4 py-3">
                            <span class="px-2 py-1 rounded text-xs font-semibold {{ in_array($user->role, ['admin', 'developer'], true) ? 'bg-brand-100 text-brand-800' : 'bg-gray-200 text-gray-700' }}">
                                {{ strtoupper($user->role ?: 'USER') }}
                            </span>
                        </td>
                        <td class="px-4 py-3">
                            @if(auth()->id() !== $user->id)
                                <form action="{{ route('users.updateRole', $user) }}" method="POST" class="flex items-center gap-2">
                                    @csrf
                                    @method('PATCH')
                                    <select name="role" aria-label="Role untuk {{ $user->name }}" class="border border-gray-300 rounded-md px-2.5 py-1 text-sm focus:border-brand-600 focus:outline-none focus:ring-1 focus:ring-brand-600">
                                        <option value="user" @selected($user->role === 'user')>User</option>
                                        <option value="admin" @selected($user->role === 'admin')>Admin</option>
                                    </select>
                                    <button type="submit" class="bg-brand-600 hover:bg-brand-700 text-white px-3 py-1 rounded-md text-xs font-semibold transition-colors">
                                        Save
                                    </button>
                                </form>
                            @else
                                <span class="text-xs text-gray-400 italic">Cannot change own role</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4" class="px-4 py-8 text-gray-400 text-center">No users found.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</x-page-card>
@endsection
