import { Head, useForm } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { FormEventHandler } from 'react';

import InputError from '@/components/input-error';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AuthLayout from '@/layouts/auth-layout';

interface LoginForm {
    email: string;
    password: string;
    remember: boolean;
}

interface LoginProps {
    status?: string;
    canResetPassword: boolean;
}

export default function Login({ status, canResetPassword }: LoginProps) {
    const { data, setData, post, processing, errors, reset } = useForm<LoginForm>({
        email: '',
        password: '',
        remember: false,
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('login'), {
            onFinish: () => reset('password'),
        });
    };

    return (
        <AuthLayout title="Masuk ke akun Anda" description="Masukkan email dan password Anda di bawah untuk masuk">
            <Head title="Masuk - TomSkyShop" />

            <form className="flex flex-col gap-6" onSubmit={submit}>
                <div className="grid gap-6">
                    <div className="grid gap-2">
                        <Label htmlFor="email" className="text-white">Alamat Email</Label>
                        <Input
                            id="email"
                            type="email"
                            required
                            autoFocus
                            tabIndex={1}
                            autoComplete="email"
                            value={data.email}
                            onChange={(e) => setData('email', e.target.value)}
                            placeholder="email@example.com"
                            className="bg-[#232631] border-[#2a2d39] text-white placeholder:text-[#8a8f9e] focus:border-blue-500"
                        />
                        <InputError message={errors.email} />
                    </div>

                    <div className="grid gap-2">
                        <div className="flex items-center">
                            <Label htmlFor="password" className="text-white">Password</Label>
                            {canResetPassword && (
                                <TextLink href={route('password.request')} className="ml-auto text-sm text-blue-400 hover:text-blue-300" tabIndex={5}>
                                    Lupa password?
                                </TextLink>
                            )}
                        </div>
                        <Input
                            id="password"
                            type="password"
                            required
                            tabIndex={2}
                            autoComplete="current-password"
                            value={data.password}
                            onChange={(e) => setData('password', e.target.value)}
                            placeholder="Password"
                            className="bg-[#232631] border-[#2a2d39] text-white placeholder:text-[#8a8f9e] focus:border-blue-500"
                        />
                        <InputError message={errors.password} />
                    </div>

                    <div className="flex items-center space-x-3">
                        <Checkbox id="remember" name="remember" tabIndex={3} />
                        <Label htmlFor="remember" className="text-[#8a8f9e]">Ingat saya</Label>
                    </div>

                    <Button 
                        type="submit" 
                        className="mt-4 w-full bg-gradient-to-r from-[#1e40af] to-[#3b82f6] hover:from-blue-700 hover:to-blue-500 text-white font-bold"
                        tabIndex={4} 
                        disabled={processing}
                    >
                        {processing && <LoaderCircle className="h-4 w-4 animate-spin" />}
                        Masuk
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
                        Masuk dengan Akun Google
                    </a>
                </div>

                <div className="text-[#8a8f9e] text-center text-sm">
                    Tidak punya akun?{' '}
                    <TextLink href={route('register')} className="text-blue-400 hover:text-blue-300" tabIndex={5}>
                        Daftar
                    </TextLink>
                </div>
            </form>

            {status && <div className="mb-4 text-center text-sm font-medium text-green-400">{status}</div>}
        </AuthLayout>
    );
}
