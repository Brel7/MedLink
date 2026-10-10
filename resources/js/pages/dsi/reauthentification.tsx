import { Form, Head } from '@inertiajs/react';
import { REGEXP_ONLY_DIGITS } from 'input-otp';
import { useState } from 'react';
import ReauthentificationController from '@/actions/App/Http/Controllers/Dsi/ReauthentificationController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    InputOTP,
    InputOTPGroup,
    InputOTPSlot,
} from '@/components/ui/input-otp';
import { OTP_MAX_LENGTH } from '@/hooks/use-two-factor-auth';

/** Ré-authentification du DSI (DSI-01) : un code TOTP, valable 5 minutes pour les actions sensibles. */
export default function Reauthentification() {
    const [code, setCode] = useState('');

    return (
        <>
            <Head title="Confirmez avec votre code" />
            <div className="flex max-w-md flex-col gap-6 p-4">
                <Heading
                    title="Confirmez avec votre code"
                    description="Cette action modifie des droits ou la sécurité du portail. Saisissez le code de votre application d’authentification ; il vous dispense de le ressaisir pendant 5 minutes."
                />

                <Form
                    {...ReauthentificationController.store.form()}
                    resetOnError
                    onError={() => setCode('')}
                    className="flex flex-col items-start gap-4"
                >
                    {({ errors, processing }) => (
                        <>
                            <InputOTP
                                name="code"
                                maxLength={OTP_MAX_LENGTH}
                                value={code}
                                onChange={(value) => setCode(value)}
                                disabled={processing}
                                pattern={REGEXP_ONLY_DIGITS}
                                autoFocus
                            >
                                <InputOTPGroup>
                                    {Array.from(
                                        { length: OTP_MAX_LENGTH },
                                        (_, index) => (
                                            <InputOTPSlot
                                                key={index}
                                                index={index}
                                            />
                                        ),
                                    )}
                                </InputOTPGroup>
                            </InputOTP>
                            <InputError message={errors.code} />
                            <Button
                                disabled={
                                    processing || code.length < OTP_MAX_LENGTH
                                }
                            >
                                Confirmer
                            </Button>
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}
