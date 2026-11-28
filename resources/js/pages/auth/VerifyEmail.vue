<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { logout } from '@/routes';
import { send } from '@/routes/verification';

defineOptions({
    layout: {
        title: 'Email verification',
        description:
            'Please verify your email address by clicking on the link we just emailed to you.',
    },
});

defineProps<{
    status?: string;
    mailTransport: string;
    mailError?: { reference: string } | null;
    mailDiagnostics?: {
        applicationPath: string;
        activeMailer: string;
        environmentFileMailer: string;
        processEnvironmentMailer: string;
        configurationCached: boolean;
    } | null;
}>();
</script>

<template>
    <Head title="Email verification" />

    <div
        v-if="mailError"
        role="alert"
        class="mb-6 rounded-lg border border-destructive/30 bg-destructive/10 p-4 text-left text-sm text-destructive"
    >
        <p class="font-semibold">We could not send your verification email.</p>
        <p class="mt-1">
            The mail server returned an error. Please try again later. If the
            problem continues, share this reference with your administrator:
            <code class="font-mono">{{ mailError.reference }}</code>
        </p>
        <p class="mt-2 text-xs">
            The detailed, credential-redacted error is recorded in the Laravel
            application log.
        </p>
    </div>

    <div
        v-else-if="mailTransport === 'log'"
        role="alert"
        class="mb-6 rounded-lg border border-amber-500/30 bg-amber-500/10 p-4 text-left text-sm text-amber-800 dark:text-amber-200"
    >
        <p class="font-semibold">Email is not being delivered to your inbox.</p>
        <p class="mt-1">
            This running Laravel app is using the <code>log</code> mail
            transport, which writes messages to a local log instead of Gmail.
        </p>
        <div
            v-if="mailDiagnostics?.environmentFileMailer === 'smtp' && mailDiagnostics.processEnvironmentMailer === 'log'"
            class="mt-3 border-t border-amber-500/20 pt-3 text-xs"
        >
            <p class="font-semibold">
                The PHP process inherited <code>MAIL_MAILER=log</code>, which
                overrides the <code>smtp</code> value in <code>.env</code>.
            </p>
            <p class="mt-1">
                Stop the running server with Ctrl+C, then run these commands in
                that same PowerShell terminal:
            </p>
            <pre class="mt-2 overflow-x-auto rounded bg-black/10 p-2"><code>Remove-Item Env:MAIL_MAILER -ErrorAction SilentlyContinue
php artisan config:clear
composer run dev</code></pre>
        </div>
        <dl
            v-if="mailDiagnostics"
            class="mt-3 grid gap-1 border-t border-amber-500/20 pt-3 text-xs"
        >
            <div><dt class="inline font-semibold">App folder:</dt> <dd class="inline break-all">{{ mailDiagnostics.applicationPath }}</dd></div>
            <div><dt class="inline font-semibold">Mailer in this app:</dt> <dd class="inline">{{ mailDiagnostics.activeMailer }}</dd></div>
            <div><dt class="inline font-semibold">Mailer in .env:</dt> <dd class="inline">{{ mailDiagnostics.environmentFileMailer }}</dd></div>
            <div><dt class="inline font-semibold">Mailer in process:</dt> <dd class="inline">{{ mailDiagnostics.processEnvironmentMailer }}</dd></div>
            <div><dt class="inline font-semibold">Config cached:</dt> <dd class="inline">{{ mailDiagnostics.configurationCached ? 'yes' : 'no' }}</dd></div>
        </dl>
    </div>

    <div
        v-else-if="status === 'verification-link-sent'"
        role="status"
        class="mb-6 rounded-lg border border-green-600/20 bg-green-600/10 p-4 text-left text-sm text-green-700 dark:text-green-300"
    >
        <p class="font-semibold">Your mail server accepted the verification message.</p>
        <p class="mt-1">
            Check the inbox for your registration email, including Spam or Junk.
            If it does not arrive, confirm the recipient address and your SMTP
            account settings.
        </p>
    </div>

    <div
        v-else-if="status === 'email-already-verified'"
        role="status"
        class="mb-6 rounded-lg border border-green-600/20 bg-green-600/10 p-4 text-left text-sm text-green-700 dark:text-green-300"
    >
        This email address is already verified. You can continue to your
        account.
    </div>

    <Form
        v-bind="send.form()"
        class="space-y-6 text-center"
        v-slot="{ processing }"
    >
        <Button :disabled="processing" variant="secondary">
            <Spinner v-if="processing" />
            Resend verification email
        </Button>

        <TextLink :href="logout()" as="button" class="mx-auto block text-sm">
            Log out
        </TextLink>
    </Form>
</template>
