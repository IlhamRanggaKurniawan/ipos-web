import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import PrimaryButton from '@/Components/PrimaryButton';
import TextInput from '@/Components/TextInput';
import GuestLayout from '@/Layouts/GuestLayout';
import { Head, Link, useForm } from '@inertiajs/react';
import { FormEventHandler } from 'react';

type Props = { token: string; valid: boolean; email: string | null; company: string | null };

const fields = [
    { key: 'name', label: 'Nama Anda', type: 'text', auto: 'name' },
    { key: 'email', label: 'Email', type: 'email', auto: 'email' },
    { key: 'username', label: 'Username', type: 'text', auto: 'username' },
    { key: 'password', label: 'Kata sandi', type: 'password', auto: 'new-password' },
    { key: 'password_confirmation', label: 'Ulangi kata sandi', type: 'password', auto: 'new-password' },
] as const;

export default function AcceptInvitation({ token, valid, email, company }: Props) {
    const { data, setData, post, processing, errors, reset } = useForm({
        name: '',
        email: email ?? '',
        username: '',
        password: '',
        password_confirmation: '',
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('invitation.store', token), { onFinish: () => reset('password', 'password_confirmation') });
    };

    if (!valid) {
        return (
            <GuestLayout>
                <Head title="Undangan" />
                <p className="text-sm text-gray-700">Undangan tidak berlaku, sudah dipakai, atau sudah lewat 7 hari. Minta Administrator membuat undangan baru.</p>
                <Link href={route('login')} className="mt-4 inline-block text-sm text-indigo-600 underline">Ke halaman masuk</Link>
            </GuestLayout>
        );
    }

    return (
        <GuestLayout>
            <Head title="Terima Undangan" />
            <p className="mb-4 text-sm text-gray-700">Anda diundang bergabung ke <strong>{company}</strong>. Lengkapi data akun Anda.</p>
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
                <InputError message={(errors as Record<string, string>).token} className="mt-2" />
                <div className="mt-4 flex justify-end">
                    <PrimaryButton disabled={processing}>Buat akun</PrimaryButton>
                </div>
            </form>
        </GuestLayout>
    );
}
