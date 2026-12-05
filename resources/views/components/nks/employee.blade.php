@props(['user'])

<div class="employee">
    <div>
        <span>{{ $user->full_name ?? $user->email }}</span>
        <small>{{ $user->position ?? ucfirst($user->role) }}</small>
    </div>
    <div class="employee-avatar">
        @if ($user->hasCustomPhoto())
            <img src="{{ $user->profile_photo_url }}" alt="{{ $user->full_name }}" style="width:100%;height:100%;object-fit:cover;border-radius:50%;">
        @else
            <i class="fa-solid fa-user"></i>
        @endif
    </div>
</div>