import { Link, usePage } from '@inertiajs/react';
import AppLayout from '../../Components/AppLayout';
import { CsrfField, FieldError } from '../../Components/FormFields';
import type { SharedPageProps, Stylist } from '../../types';

type Props = {
    stylist: Pick<Stylist, 'id' | 'name' | 'specialization'> & {
        phone: string;
        is_archived: boolean;
    };
};

export default function EditStylist({ stylist }: Props) {
    const { old } = usePage<SharedPageProps>().props;

    return (
        <AppLayout title="Edit stylist">
            <div className="mx-auto max-w-3xl space-y-6">
                <Link className="inline-flex items-center gap-2 text-sm font-medium text-subtle transition hover:text-foreground" href="/stylists">← Back to stylists</Link>
                <section className="overflow-hidden rounded-3xl border border-border bg-surface shadow-card">
                    <div className="border-b border-border bg-linear-to-r from-[#5f4549] to-[#76575d] px-5 py-5 text-white sm:px-6">
                        <p className="text-xs font-medium uppercase tracking-[0.2em] text-white/75">Studio team</p>
                        <h1 className="mt-1 text-2xl font-semibold tracking-tight">Edit stylist</h1>
                        <p className="mt-1 text-sm text-white/80">{stylist.is_archived ? 'Archived stylist' : 'Active stylist'}</p>
                    </div>
                    <form action={`/stylists/${stylist.id}`} method="post">
                        <CsrfField />
                        <input name="_method" type="hidden" value="PUT" />
                        <div className="grid gap-5 p-5 sm:grid-cols-2 sm:p-6">
                            <label className="block text-sm font-medium text-foreground" htmlFor="name">Name
                                <input className="mt-2 block h-11 w-full rounded-xl border border-border bg-surface px-4 text-sm shadow-sm placeholder:text-subtle/70 focus:border-brand focus:outline-none focus:ring-4 focus:ring-brand/10" autoComplete="name" defaultValue={old.name ?? stylist.name} id="name" maxLength={255} name="name" required />
                                <FieldError name="name" />
                            </label>
                            <label className="block text-sm font-medium text-foreground" htmlFor="phone">Phone number
                                <input className="mt-2 block h-11 w-full rounded-xl border border-border bg-surface px-4 text-sm shadow-sm placeholder:text-subtle/70 focus:border-brand focus:outline-none focus:ring-4 focus:ring-brand/10" autoComplete="tel" defaultValue={old.phone ?? stylist.phone} id="phone" maxLength={30} name="phone" required type="tel" />
                                <FieldError name="phone" />
                            </label>
                            <label className="block text-sm font-medium text-foreground sm:col-span-2" htmlFor="specialization">Specialization
                                <input className="mt-2 block h-11 w-full rounded-xl border border-border bg-surface px-4 text-sm shadow-sm placeholder:text-subtle/70 focus:border-brand focus:outline-none focus:ring-4 focus:ring-brand/10" defaultValue={old.specialization ?? stylist.specialization} id="specialization" maxLength={255} name="specialization" required />
                                <FieldError name="specialization" />
                            </label>
                        </div>
                        <div className="flex flex-col-reverse justify-end gap-2 border-t border-border bg-muted/40 px-5 py-4 sm:flex-row sm:px-6">
                            <Link className="inline-flex h-11 items-center justify-center rounded-xl border border-border bg-surface px-4 text-sm font-medium transition hover:bg-muted" href="/stylists">Cancel</Link>
                            <button className="inline-flex h-11 items-center justify-center rounded-xl bg-brand px-5 text-sm font-medium text-white shadow-sm transition hover:bg-brand-dark" type="submit">Save changes</button>
                        </div>
                    </form>
                </section>
            </div>
        </AppLayout>
    );
}
