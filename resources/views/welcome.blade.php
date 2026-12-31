<x-guest-layout>
    <h1 class="text-2xl font-bold text-gray-900 dark:text-white">Real-Time Chat</h1>
    <p class="mt-3 text-gray-700 dark:text-gray-300">One shared room for signed-in members. Read the latest messages, join the conversation, and edit or delete your own posts.</p>
    <div class="mt-6 flex items-center gap-5">
        @auth
            <a class="rounded-md bg-indigo-700 px-5 py-2 font-semibold text-white" href="{{ route('dashboard') }}">Open chat</a>
        @else
            <a class="rounded-md bg-indigo-700 px-5 py-2 font-semibold text-white" href="{{ route('login') }}">Sign in</a>
            <a class="text-indigo-700 hover:underline dark:text-indigo-300" href="{{ route('register') }}">Create account</a>
        @endauth
    </div>
</x-guest-layout>
