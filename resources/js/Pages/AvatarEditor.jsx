import React, {useEffect, useState} from 'react';
import {useForm} from '@inertiajs/react';

export default function AvatarEditor({user}) {
    const form = useForm({avatar: null});
    const [preview, setPreview] = useState(null);

    useEffect(() => {
        if (!form.data.avatar) {
            setPreview(null);
            return;
        }
        const url = URL.createObjectURL(form.data.avatar);
        setPreview(url);
        return () => URL.revokeObjectURL(url);
    }, [form.data.avatar]);

    function upload(event) {
        event.preventDefault();
        const input = event.currentTarget;
        form.post('/penyewa/pengaturan/foto', {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                input.reset();
            },
        });
    }

    return <section className="panel avatar-editor">
        <div className="avatar-editor-body">
            <span className="avatar avatar-large">
                {preview || user.avatar_url ? <img src={preview || user.avatar_url} alt="Foto profil"/> : user.name.charAt(0)}
            </span>
            <div>
                <h2>Foto profil</h2>
                <p>JPG, PNG atau WebP hingga 2 MB.</p>
            </div>
        </div>
        <form onSubmit={upload}>
            <label className="secondary-action photo-input">
                {form.data.avatar ? 'Pilih ulang' : 'Pilih foto'}
                <input type="file" accept="image/jpeg,image/png,image/webp" disabled={form.processing}
                    onChange={e => form.setData('avatar', e.target.files[0] || null)} required/>
            </label>
            {form.data.avatar && <button className="primary-action" disabled={form.processing}>
                {form.processing ? 'Mengunggah…' : 'Simpan foto'}
            </button>}
            {form.errors.avatar && <p className="error" role="alert">{form.errors.avatar}</p>}
            {form.recentlySuccessful && <p className="success" role="status">Foto profil tersimpan.</p>}
        </form>
    </section>;
}
