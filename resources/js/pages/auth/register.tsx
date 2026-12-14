import { Head, useForm } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { FormEventHandler, useState } from 'react';

import InputError from '@/components/input-error';
import { SecurityCaptcha } from '@/components/security-captcha';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AuthLayout from '@/layouts/auth-layout';

type RegisterForm = {
    name: string;
    email: string;
    password: string;
    password_confirmation: string;
    cf_turnstile_response: string;
};

interface RegisterProps {
    turnstileSiteKey?: string;
}

export default function Register({ turnstileSiteKey = '' }: RegisterProps) {
    const [captchaRefreshKey, setCaptchaRefreshKey] = useState(0);
    const { data, setData, post, processing, errors, reset } = useForm<RegisterForm>({
        name: '',
        email: '',
        password: '',
        password_confirmation: '',
        cf_turnstile_response: '',
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        if (processing) return;
        post(route('register'), {
            onFinish: () => {
                reset('password', 'password_confirmation', 'cf_turnstile_response');
                setCaptchaRefreshKey((prev) => prev + 1);
            },
        });
    };

    return (
        <AuthLayout title="Buat akun baru" description="Masukkan detail Anda di bawah untuk membuat akun">
            <Head title="Daftar - TomSkyShop" />
            <form className="flex flex-col gap-6" onSubmit={submit}>
                <div className="grid gap-6">
                    <div className="grid gap-2">
                        <Label htmlFor="name" className="text-white">Nama</Label>
                        <Input
                            id="name"
                            type="text"
                            required
                            autoFocus
                            tabIndex={1}
                            autoComplete="name"
                            value={data.name}
                            onChange={(e) => setData('name', e.target.value)}
                            disabled={processing}
                            placeholder="Nama lengkap"
                            className="bg-[#232631] border-[#2a2d39] text-white placeholder:text-[#8a8f9e] focus:border-blue-500"
                        />
                        <InputError message={errors.name} className="mt-2" />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="email" className="text-white">Alamat Email</Label>
                        <Input
                            id="email"
                            type="email"
                            required
                            tabIndex={2}
                            autoComplete="email"
                            value={data.email}
                            onChange={(e) => setData('email', e.target.value)}
                            disabled={processing}
                            placeholder="email@example.com"
                            className="bg-[#232631] border-[#2a2d39] text-white placeholder:text-[#8a8f9e] focus:border-blue-500"
                        />
                        <InputError message={errors.email} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="password" className="text-white">Password</Label>
                        <Input
                            id="password"
                            type="password"
                            required
                            tabIndex={3}
                            autoComplete="new-password"
                            value={data.password}
                            onChange={(e) => setData('password', e.target.value)}
                            disabled={processing}
                            placeholder="Password"
                            className="bg-[#232631] border-[#2a2d39] text-white placeholder:text-[#8a8f9e] focus:border-blue-500"
                        />
                        <InputError message={errors.password} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="password_confirmation" className="text-white">Konfirmasi Password</Label>
                        <Input
                            id="password_confirmation"
                            type="password"
                            required
                            tabIndex={4}
                            autoComplete="new-password"
                            value={data.password_confirmation}
                            onChange={(e) => setData('password_confirmation', e.target.value)}
                            disabled={processing}
                            placeholder="Konfirmasi password"
                            className="bg-[#232631] border-[#2a2d39] text-white placeholder:text-[#8a8f9e] focus:border-blue-500"
                        />
                        <InputError message={errors.password_confirmation} />
                    </div>

                    <SecurityCaptcha
                        siteKey={turnstileSiteKey}
                        value={data.cf_turnstile_response}
                        onChange={(token) => setData('cf_turnstile_response', token)}
                        error={errors.cf_turnstile_response}
                        refreshKey={captchaRefreshKey}
                    />

                    <Button 
                        type="submit" 
                        className="mt-2 w-full cursor-pointer bg-gradient-to-r from-[#1e40af] to-[#3b82f6] hover:from-blue-700 hover:to-blue-500 text-white font-bold"
                        tabIndex={5} 
                        disabled={processing || !data.cf_turnstile_response}
                    >
                        {processing && <LoaderCircle className="h-4 w-4 animate-spin" />}
                        Buat Akun
                    </Button>

                    <div className="relative flex items-center py-1">
                        <div className="flex-grow border-t border-[#2a2d39]" />
                        <span className="mx-3 flex-shrink text-xs uppercase tracking-wider text-[#8a8f9e]">atau</span>
                        <div className="flex-grow border-t border-[#2a2d39]" />
                    </div>

                    <a
                        href="/auth/google/redirect"
                        className="inline-flex h-10 w-full items-center justify-center gap-2.5 rounded-md border border-[#2a2d39] bg-[#232631] px-4 py-2 text-sm font-semibold text-white transition hover:border-blue-500 hover:bg-[#2a2d39]"
                    >
                        <svg className="h-4 w-4" viewBox="0 0 24 24" aria-hidden="true">
                            <path
                                fill="#EA4335"
                                d="M12 10.2v3.9h5.5c-.24 1.26-.97 2.33-2.06 3.05l3.33 2.58c1.94-1.79 3.06-4.43 3.06-7.56 0-.73-.07-1.43-.19-2.1H12z"
                            />
                            <path
                                fill="#34A853"
                                d="M12 22c2.77 0 5.1-.92 6.8-2.49l-3.33-2.58c-.92.62-2.1.99-3.47.99-2.67 0-4.93-1.8-5.74-4.22l-3.44 2.66C4.52 19.75 7.98 22 12 22z"
                            />
                            <path
                                fill="#FBBC05"
                                d="M6.26 13.7A5.99 5.99 0 0 1 5.94 12c0-.59.11-1.16.32-1.7L2.82 7.64A9.98 9.98 0 0 0 2 12c0 1.61.39 3.13 1.08 4.47l3.18-2.77z"
                            />
                            <path
                                fill="#4285F4"
                                d="M12 5.98c1.51 0 2.86.52 3.93 1.54l2.94-2.94C17.09 2.91 14.77 2 12 2 7.98 2 4.52 4.25 2.82 7.64l3.44 2.66C7.07 7.78 9.33 5.98 12 5.98z"
                            />
                        </svg>
                        Daftar & Masuk dengan Google
                    </a>
                </div>

                <div className="text-[#8a8f9e] text-center text-sm">
                    Sudah punya akun?{' '}
                    <TextLink href={route('login')} className="text-blue-400 hover:text-blue-300" tabIndex={6}>
                        Masuk
                    </TextLink>
                </div>
            </form>
        </AuthLayout>
    );
}
