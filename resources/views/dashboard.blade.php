<x-app-layout>
    <div x-data="chatRoom" data-user="{{ auth()->id() }}" data-broadcast="{{ config('broadcasting.default') }}"
         class="mx-auto max-w-3xl px-4 py-8 text-slate-900 dark:text-slate-100">
        <header class="mb-5 flex flex-wrap items-center justify-between gap-3">
            <h1 class="text-2xl font-bold tracking-tight">Shared room</h1>
            <span class="flex items-center gap-2 text-sm text-slate-600 dark:text-slate-300" role="status">
                <span class="h-2 w-2 rounded-full" :class="status === 'Live' ? 'bg-emerald-500' : 'bg-amber-500'"></span>
                <span x-text="status"></span>
            </span>
        </header>
        <form @submit.prevent="save" class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-700 dark:bg-gray-800">
            <label for="message" class="text-sm font-semibold" x-text="editing ? 'Edit your message' : 'Message everyone in the room'"></label>
            <textarea id="message" x-ref="composer" x-model="draft" :readonly="saving" rows="3" required maxlength="1000"
                dir="auto" placeholder="Write a message…" @keydown.ctrl.enter.prevent="save"
                class="mt-2 block w-full resize-y rounded-lg border-slate-300 focus:border-indigo-500 focus:ring-indigo-500 dark:border-slate-600 dark:bg-gray-900"></textarea>
            <div class="mt-3 flex items-center justify-between gap-3">
                <span class="text-xs tabular-nums text-slate-600 dark:text-slate-300" x-text="draft.length + ' / 1000'"></span>
                <div class="flex gap-4">
                    <button type="button" class="text-sm hover:underline" :disabled="saving" x-show="editing" @click="edit(null)" x-cloak>Cancel</button>
                    <button class="rounded-lg bg-indigo-700 px-5 py-2 font-semibold text-white hover:bg-indigo-800 disabled:opacity-50"
                        :disabled="saving || !draft.trim()" x-text="editing ? 'Save changes' : 'Send'">Send</button>
                </div>
            </div>
        </form>
        <p x-text="error" role="alert" class="mt-3 text-sm text-red-700 dark:text-red-300"></p>
        <div class="my-4 flex flex-wrap items-center justify-between gap-3 text-sm">
            <label class="inline-flex items-center gap-2">
                <input type="checkbox" class="rounded text-indigo-700" @change="mine = $event.target.checked; load(1)">
                My messages only
            </label>
            <nav aria-label="Message pages" class="flex items-center gap-3">
                <button class="underline disabled:no-underline disabled:opacity-50" @click="load(page-1)" :disabled="loading || page <= 1">Newer</button>
                <span x-text="page + ' / ' + last"></span>
                <button class="underline disabled:no-underline disabled:opacity-50" @click="load(page+1)" :disabled="loading || page >= last">Older</button>
            </nav>
        </div>
        <p x-cloak x-show="!loading && !messages.length && !error" class="py-10 text-center">No messages yet.</p>
        <ol class="divide-y divide-slate-200 dark:divide-slate-700" aria-label="Messages, newest first">
            <template x-for="message in messages" :key="message.id">
                <li class="py-4">
                    <div class="flex flex-wrap items-baseline gap-2">
                        <strong class="break-all" x-text="message.user.name"></strong>
                        <time class="text-xs text-slate-600 dark:text-slate-300" :datetime="message.created_at"
                            x-text="new Date(message.created_at).toLocaleString()"></time>
                        <div x-show="viewer === message.user_id" class="ms-auto flex gap-3 text-sm">
                            <button class="text-indigo-700 hover:underline dark:text-indigo-300" :disabled="saving" @click="edit(message)">Edit</button>
                            <button class="text-red-700 hover:underline dark:text-red-300" :disabled="saving" @click="remove(message.id)">Delete</button>
                        </div>
                    </div>
                    <p dir="auto" class="mt-1 whitespace-pre-wrap break-words" x-text="message.content"></p>
                </li>
            </template>
        </ol>
    </div>
</x-app-layout>
