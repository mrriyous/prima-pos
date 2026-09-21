<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { Monitor, ShieldCheck } from '@lucide/vue';
import { computed, ref } from 'vue';
import CustomSelect from '@/components/CustomSelect.vue';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/login';
import { request } from '@/routes/password';

type Portal = 'management' | 'cashier';
type PosMachineOption = {
    code: string;
    name: string;
};

const props = defineProps<{
    status?: string;
    canResetPassword: boolean;
    initialPortal: Portal;
    username: string;
    posMachineCode: string;
    posMachines: PosMachineOption[];
}>();

const portal = ref<Portal>(props.initialPortal);
const selectedPosMachineCode = ref(
    props.posMachines.some((machine) => machine.code === props.posMachineCode)
        ? props.posMachineCode
        : props.posMachines.length === 1
          ? props.posMachines[0].code
          : '',
);
const posMachineOptions = computed(() =>
    props.posMachines.map((machine) => ({
        value: machine.code,
        label: `${machine.code} — ${machine.name}`,
    })),
);

defineOptions({
    layout: {
        title: 'Login PrimaPOS',
        description: 'Pilih akses admin atau operasional kasir.',
    },
});
</script>

<template>
    <Head title="Masuk" />

    <div
        v-if="status"
        class="mb-4 text-center text-sm font-medium text-green-600"
    >
        {{ status }}
    </div>

    <div
        class="bg-muted mb-2 grid grid-cols-2 rounded-xl p-1"
        role="tablist"
        aria-label="Jenis akses"
    >
        <button
            type="button"
            role="tab"
            :aria-selected="portal === 'management'"
            class="flex h-10 items-center justify-center gap-2 rounded-lg text-sm font-semibold transition cursor-pointer"
            :class="
                portal === 'management'
                    ? 'bg-background text-foreground shadow-sm'
                    : 'text-muted-foreground hover:text-foreground'
            "
            @click="portal = 'management'"
        >
            <ShieldCheck class="size-4" />Admin
        </button>
        <button
            type="button"
            role="tab"
            :aria-selected="portal === 'cashier'"
            class="flex h-10 items-center justify-center gap-2 rounded-lg text-sm font-semibold transition cursor-pointer"
            :class="
                portal === 'cashier'
                    ? 'bg-background text-foreground shadow-sm'
                    : 'text-muted-foreground hover:text-foreground'
            "
            @click="portal = 'cashier'"
        >
            <Monitor class="size-4" />Kasir
        </button>
    </div>

    <Form
        v-bind="store.form()"
        :reset-on-success="['password']"
        v-slot="{ errors, processing }"
        class="flex flex-col gap-6"
    >
        <input type="hidden" name="portal" :value="portal" />

        <div class="grid gap-5">
            <div class="app-form-field">
                <Label for="username" required>Username</Label>
                <Input
                    id="username"
                    name="username"
                    :default-value="username"
                    required
                    autofocus
                    autocomplete="username"
                    placeholder="Username"
                />
                <InputError :message="errors.username" />
            </div>

            <div v-if="portal === 'cashier'" class="app-form-field">
                <Label for="pos-machine-code" required>POS Machine</Label>
                <input
                    type="hidden"
                    name="pos_machine_code"
                    :value="selectedPosMachineCode"
                />
                <CustomSelect
                    id="pos-machine-code"
                    :class="'bg-white!'"
                    v-model="selectedPosMachineCode"
                    :options="posMachineOptions"
                    placeholder="Pilih mesin POS"
                    :disabled="posMachines.length === 0"
                />
                <p
                    class="text-xs"
                    :class="
                        posMachines.length === 0
                            ? 'text-destructive'
                            : 'text-muted-foreground'
                    "
                >
                    {{
                        posMachines.length === 0
                            ? 'Belum ada mesin POS aktif. Hubungi admin.'
                            : 'Pilih mesin untuk shift ini.'
                    }}
                </p>
                <InputError :message="errors.pos_machine_code" />
            </div>

            <div class="app-form-field">
                <div class="flex items-center justify-between">
                    <Label for="password" required>Password</Label>
                    <TextLink
                        v-if="canResetPassword && portal === 'management'"
                        :href="request()"
                        class="text-sm"
                    >
                        Lupa password?
                    </TextLink>
                </div>
                <PasswordInput
                    id="password"
                    name="password"
                    required
                    autocomplete="current-password"
                    placeholder="Password"
                />
                <InputError :message="errors.password" />
            </div>

            <Label for="remember" class="flex items-center gap-3">
                <Checkbox id="remember" name="remember" />
                <span class="text-sm">Ingat saya</span>
            </Label>

            <Button
                type="submit"
                class="w-full"
                :disabled="
                    processing ||
                    (portal === 'cashier' && !selectedPosMachineCode)
                "
            >
                <Spinner v-if="processing" />
                {{
                    processing
                        ? 'Memeriksa akun…'
                        : portal === 'cashier'
                          ? 'Login'
                          : 'Login'
                }}
            </Button>
        </div>
    </Form>
</template>
