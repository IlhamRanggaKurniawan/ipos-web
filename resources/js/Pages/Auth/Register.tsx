import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import PrimaryButton from '@/Components/PrimaryButton';
import TextInput from '@/Components/TextInput';
import GuestLayout from '@/Layouts/GuestLayout';
import { Head, Link, useForm } from '@inertiajs/react';
import { FormEventHandler } from 'react';

const fields = [
    { key: 'company_name', label: 'Nama perusahaan', type: 'text', auto: 'organization' },
    { key: 'name', label: 'Nama Anda', type: 'text', auto: 'name' },
    { key: 'email', label: 'Email', type: 'email', auto: 'email' },
    { key: 'username', label: 'Username', type: 'text', auto: 'username' },
    { key: 'password', label: 'Kata sandi', type: 'password', auto: 'new-password' },
    { key: 'password_confirmation', label: 'Ulangi kata sandi', type: 'password', auto: 'new-password' },
] as const;

export default function Register() {
    const { data, setData, post, processing, errors, reset } = useForm({
        company_name: '',
        name: '',
        email: '',
        username: '',
        password: '',
        password_confirmation: '',
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('register'), { onFinish: () => reset('password', 'password_confirmation') });
    };

    return (
        <GuestLayout>
            <Head title="Daftarkan Perusahaan" />
            <form onSubmit={submit}>
                {fields.map((f, i) => (
                    <div key={f.key} className={i === 0 ? '' : 'mt-4'}>
                        <InputLabel htmlFor={f.key} value={f.label} />
                        <TextInput
                            id={f.key}
                            type={f.type}
                            name={f.key}
                            value={data[f.key]}
                            className="mt-1 block w-full"
                            autoComplete={f.auto}
                            isFocused={i === 0}
                            onChange={(e) => setData(f.key, e.target.value)}
                            required
                        />
                        <InputError message={errors[f.key]} className="mt-2" />
                    </div>
                ))}

                <div className="mt-4 flex items-center justify-end">
                    <Link href={route('login')} className="text-sm text-gray-600 underline">
                        Sudah punya akun?
                    </Link>
                    <PrimaryButton className="ms-4" disabled={processing}>
                        Daftar
                    </PrimaryButton>
                </div>
            </form>
        </GuestLayout>
    );
}