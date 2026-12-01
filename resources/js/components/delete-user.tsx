import { t } from '@/lib/i18n';
import { Form } from '@inertiajs/react';
import { useRef } from 'react';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { ozSecondaryButtonClass } from '@/components/station/oz-field';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { cn } from '@/lib/utils';

/** What Google-only accounts type to confirm (ProfileDeleteRequest::CONFIRMATION). */
const CONFIRMATION = 'DELETE';

export default function DeleteUser({ hasPassword }: { hasPassword: boolean }) {
    const confirmInput = useRef<HTMLInputElement>(null);

    return (
        <Dialog>
            <DialogTrigger asChild>
                <button
                    type="button"
                    data-test="delete-user-button"
                    className={cn(
                        ozSecondaryButtonClass,
                        'text-red-700 hover:border-red-700',
                    )}
                >
                    {t('Delete account')}
                </button>
            </DialogTrigger>
            <DialogContent>
                <DialogTitle>
                    {t('Are you sure you want to delete your account?')}
                </DialogTitle>
                <DialogDescription>
                    {t(
                        'Your account, OZ Poin and history are deleted for good.',
                    )}{' '}
                    {hasPassword
                        ? t('Enter your password to confirm.')
                        : t('Type :phrase to confirm.', {
                              phrase: CONFIRMATION,
                          })}
                </DialogDescription>

                <Form
                    {...ProfileController.destroy.form()}
                    options={{
                        preserveScroll: true,
                    }}
                    onError={() => confirmInput.current?.focus()}
                    resetOnSuccess
                    className="space-y-6"
                >
                    {({ resetAndClearErrors, processing, errors }) => (
                        <>
                            {hasPassword ? (
                                <div className="grid gap-2">
                                    <Label
                                        htmlFor="delete-password"
                                        className="sr-only"
                                    >
                                        {t('Password')}
                                    </Label>
                                    <PasswordInput
                                        id="delete-password"
                                        name="password"
                                        ref={confirmInput}
                                        placeholder={t('Password')}
                                        autoComplete="current-password"
                                    />
                                    <InputError message={errors.password} />
                                </div>
                            ) : (
                                <div className="grid gap-2">
                                    <Label
                                        htmlFor="delete-confirmation"
                                        className="sr-only"
                                    >
                                        {t('Type :phrase to confirm.', {
                                            phrase: CONFIRMATION,
                                        })}
                                    </Label>
                                    <Input
                                        id="delete-confirmation"
                                        name="confirmation"
                                        ref={confirmInput}
                                        placeholder={CONFIRMATION}
                                        autoComplete="off"
                                        autoCapitalize="characters"
                                        spellCheck={false}
                                    />
                                    <InputError message={errors.confirmation} />
                                </div>
                            )}

                            <DialogFooter className="gap-2">
                                <DialogClose asChild>
                                    <Button
                                        variant="secondary"
                                        onClick={() => resetAndClearErrors()}
                                    >
                                        {t('Cancel')}
                                    </Button>
                                </DialogClose>

                                <Button
                                    variant="destructive"
                                    disabled={processing}
                                    asChild
                                >
                                    <button
                                        type="submit"
                                        data-test="confirm-delete-user-button"
                                    >
                                        {t('Delete account')}
                                    </button>
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}
