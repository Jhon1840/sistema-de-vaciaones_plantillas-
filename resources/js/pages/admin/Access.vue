<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Roles y permisos', href: '/admin/access' }],
    },
});

type Role = { id: number; key: string; name: string; permissions: string[] };
type Member = {
    id: number;
    name: string;
    email: string;
    active: boolean;
    email_verified_at: string | null;
    roles: number[];
};
type PageLink = {
    label: string;
    url: string | null;
    page?: number;
    active: boolean;
};

const props = defineProps<{
    roles: Role[];
    users: { data: Member[]; links: PageLink[] };
    permissions: Record<string, string>;
}>();
const roleId = ref<number | null>(null);
const memberId = ref<number | null>(null);
const member = computed(() =>
    props.users.data.find((user) => user.id === memberId.value),
);
const role = useForm({ name: '', permissions: [] as string[] });
const access = useForm({ roles: [] as number[] });

function selectRole(entry?: Role) {
    roleId.value = entry?.id ?? null;
    role.name = entry?.name ?? '';
    role.permissions = [...(entry?.permissions ?? [])];
    role.clearErrors();
}

function saveRole() {
    if (roleId.value !== null) {
        role.put(`/admin/access/roles/${roleId.value}`, {
            preserveScroll: true,
        });
    } else {
        role.post('/admin/access/roles', {
            preserveScroll: true,
            onSuccess: () => selectRole(),
        });
    }
}

function selectMember(entry: Member) {
    memberId.value = entry.id;
    access.roles = [...entry.roles];
    access.clearErrors();
}
</script>

<template>
    <Head title="Roles y permisos" />
    <main class="mx-auto w-full max-w-6xl space-y-6 p-4 md:p-6 lg:p-8">
        <header>
            <p class="text-sm font-medium text-muted-foreground">
                Administración
            </p>
            <h1 class="mt-1 text-2xl font-semibold tracking-tight">
                Roles y permisos
            </h1>
        </header>
        <div class="grid gap-6 lg:grid-cols-2">
            <section
                class="space-y-4 rounded-xl border border-border bg-card p-4 shadow-surface sm:p-5"
            >
                <h2 class="text-lg font-semibold">Roles</h2>
                <div class="flex flex-wrap gap-2">
                    <button
                        class="min-h-11 rounded-md border px-3"
                        type="button"
                        @click="selectRole()"
                    >
                        Nuevo rol
                    </button>
                    <template v-for="entry in roles" :key="entry.id">
                        <span
                            v-if="
                                entry.key === 'system-admin' ||
                                entry.key === 'talent-human'
                            "
                            class="self-center text-sm text-muted-foreground"
                            >{{ entry.name }} (protegido)</span
                        >
                        <button
                            v-else
                            type="button"
                            class="min-h-11 rounded-md border px-3"
                            :aria-pressed="roleId === entry.id"
                            @click="selectRole(entry)"
                        >
                            {{ entry.name }}
                        </button>
                    </template>
                </div>
                <form class="space-y-4" @submit.prevent="saveRole">
                    <label class="block space-y-1">
                        <span>Nombre del rol</span>
                        <input
                            v-model="role.name"
                            required
                            maxlength="100"
                            class="block min-h-11 w-full rounded-md border bg-background px-3"
                        />
                    </label>
                    <fieldset class="grid gap-1 sm:grid-cols-2">
                        <legend class="font-medium">Permisos</legend>
                        <label
                            v-for="(label, key) in permissions"
                            :key="key"
                            class="flex min-h-11 items-center gap-2 text-sm"
                        >
                            <input
                                v-model="role.permissions"
                                type="checkbox"
                                :value="key"
                            />
                            {{ label }}
                        </label>
                    </fieldset>
                    <p
                        v-for="(error, key) in role.errors"
                        :key="key"
                        role="alert"
                        class="text-sm text-destructive"
                    >
                        {{ error }}
                    </p>
                    <button
                        class="min-h-11 rounded-md bg-primary px-4 text-primary-foreground"
                        :disabled="role.processing"
                    >
                        Guardar rol
                    </button>
                </form>
            </section>
            <section
                class="space-y-4 rounded-xl border border-border bg-card p-4 shadow-surface sm:p-5"
            >
                <h2 class="text-lg font-semibold">Asignar roles</h2>
                <ul class="divide-y divide-border">
                    <li v-for="user in users.data" :key="user.id">
                        <button
                            type="button"
                            class="flex min-h-11 w-full flex-wrap items-center justify-between gap-x-3 px-2 text-left"
                            :aria-pressed="memberId === user.id"
                            @click="selectMember(user)"
                        >
                            <span>{{ user.name }}</span>
                            <span
                                class="text-sm break-all text-muted-foreground"
                                >{{ user.email
                                }}<template
                                    v-if="
                                        !user.active || !user.email_verified_at
                                    "
                                >
                                    (no habilitado)</template
                                ></span
                            >
                        </button>
                    </li>
                </ul>
                <nav
                    class="flex flex-wrap gap-2"
                    aria-label="Páginas de usuarios"
                >
                    <Link
                        v-for="link in users.links.filter(
                            (item) => item.url && item.page,
                        )"
                        :key="link.label"
                        :href="link.url!"
                        :aria-current="link.active ? 'page' : undefined"
                        class="rounded-md border px-3 py-2"
                        >{{ link.page }}</Link
                    >
                </nav>
                <form
                    v-if="member"
                    class="space-y-2"
                    @submit.prevent="
                        access.put(`/admin/access/users/${member.id}/roles`, {
                            preserveScroll: true,
                        })
                    "
                >
                    <fieldset>
                        <legend class="font-medium">
                            Roles de {{ member.name }}
                        </legend>
                        <label
                            v-for="entry in roles"
                            :key="entry.id"
                            class="flex min-h-11 items-center gap-2"
                        >
                            <input
                                v-model="access.roles"
                                type="checkbox"
                                :value="entry.id"
                            />
                            {{ entry.name }}
                        </label>
                    </fieldset>
                    <p
                        v-for="(error, key) in access.errors"
                        :key="key"
                        role="alert"
                        class="text-sm text-destructive"
                    >
                        {{ error }}
                    </p>
                    <button
                        class="min-h-11 rounded-md bg-primary px-4 text-primary-foreground"
                        :disabled="access.processing"
                    >
                        Guardar accesos
                    </button>
                </form>
            </section>
        </div>
    </main>
</template>
