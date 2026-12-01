import { t } from '@/lib/i18n';
import { Form, Head } from '@inertiajs/react';
import PasswordInput from '@/components/password-input';
import {
    OzField,
    ozInputClass,
    ozPrimaryButtonClass,
} from '@/components/station/oz-field';
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/utils';
import { store } from '@/routes/password/confirm';
import {
    index as confirmOptions,
    store as confirmStore,
} from '@/actions/Laravel/Passkeys/Http/Controllers/PasskeyConfirmationController';
import PasskeyVerify from '@/components/passkey-verify';

export default function ConfirmPassword() {
    return (
        <>
            <Head title={t('Confirm password')} />

            <PasskeyVerify
                routes={{
                    options: confirmOptions(),
                    submit: confirmStore(),
                }}
                label={t('Confirm with passkey')}
                loadingLabel={t('Confirming...')}
                separator={t('Or confirm with password')}
            />

            <Form
                {...store.form()}
                resetOnSuccess={['password']}
                className="grid gap-6"
            >
                {({ processing, errors }) => (
                    <>
                        <OzField
                            id="password"
                            label={t('Password')}
                            error={errors.password}
                        >
                            <PasswordInput
                                id="password"
                                name="password"
                                autoComplete="current-password"
                                autoFocus
                                className={ozInputClass}
                            />
                        </OzField>

                        <button
                            type="submit"
                            disabled={processing}
                            data-test="confirm-password-button"
                            className={cn(ozPrimaryButtonClass, 'w-full')}
                        >
                            {processing && <Spinner />}
                            Confirm password
                        </button>
                    </>
                )}
            </Form>
        </>
    );
}

ConfirmPassword.layout = {
    get title() {
        return t('Confirm your password');
    },
    get description() {
        return t('For your security, enter your password again to continue.');
    },
};
