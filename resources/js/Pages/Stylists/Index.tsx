import { Link } from '@inertiajs/react';
import AppLayout from '../../Components/AppLayout';
import { CsrfField, Pagination } from '../../Components/FormFields';
import type { Paginator, Stylist } from '../../types';

type StylistWithPhone = Pick<Stylist, 'id' | 'name' | 'specialization'> & { phone: string };

type Props = {
    stylists: Paginator<StylistWithPhone>;
    archivedStylists: StylistWithPhone[];
};

export default function StylistIndex({ stylists, archivedStylists }: Props) {
    return (
        <AppLayout title="Stylists">
            <div className="space-y-6">
                <section className="flex flex-col gap-4 rounded-3xl bg-linear-to-r from-[#5f4549] via-[#76575d] to-[#8b6a64] p-6 text-white shadow-soft sm:flex-row sm:items-end sm:justify-between sm:p-8">
                    <div>
                        <p className="text-xs font-medium uppercase tracking-[0.22em] text-white/75">Studio team</p>
                        <h1 className="mt-2 text-3xl font-semibold tracking-tight">Stylists</h1>
                        <p className="mt-2 text-sm text-white/80">Manage the team members available for customer bookings.</p>
                    </div>
                    <Link className="inline-flex h-11 items-center justify-center rounded-xl bg-white px-5 text-sm font-medium text-[#5f4549] shadow-sm transition hover:bg-brand-soft" href="/stylists/create">+ Add stylist</Link>
                </section>

                <section className="space-y-3">
                    <div className="text-sm font-medium text-subtle">{stylists.total} active {stylists.total === 1 ? 'stylist' : 'stylists'}</div>
                    <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        {stylists.data.length > 0 ? stylists.data.map((stylist) => (
                            <article className="rounded-3xl border border-border bg-surface p-5 shadow-card" key={stylist.id}>
                                <h2 className="text-base font-semibold text-foreground">{stylist.name}</h2>
                                <p className="mt-1 text-sm text-subtle">{stylist.specialization}</p>
                                <p className="mt-4 text-sm text-subtle">{stylist.phone}</p>
                                <div className="mt-5 flex items-center justify-between gap-3 border-t border-border pt-4">
                                    <Link className="text-sm font-medium text-brand hover:underline" href={`/stylists/${stylist.id}/edit`}>Edit</Link>
                                    <form action={`/stylists/${stylist.id}/archive`} method="post">
                                        <CsrfField />
                                        <input name="_method" type="hidden" value="PATCH" />
                                        <button className="text-sm font-medium text-danger hover:underline" type="submit">Archive</button>
                                    </form>
                                </div>
                            </article>
                        )) : (
                            <div className="rounded-3xl border border-dashed border-border bg-surface px-6 py-14 text-center sm:col-span-2 lg:col-span-3">
                                <h2 className="text-base font-semibold">No active stylists</h2>
                                <p className="mt-1 text-sm text-subtle">Add a stylist or unarchive a team member to make them available for bookings.</p>
                                <Link className="mt-5 inline-flex h-10 items-center justify-center rounded-xl bg-brand px-5 text-sm font-medium text-white transition hover:bg-brand-dark" href="/stylists/create">Add your first stylist</Link>
                            </div>
                        )}
                    </div>
                    <Pagination currentPage={stylists.current_page} lastPage={stylists.last_page} path={stylists.path} />
                </section>

                <section className="space-y-3">
                    <div>
                        <h2 className="text-lg font-semibold text-foreground">Archived stylists</h2>
                        <p className="mt-1 text-sm text-subtle">Archived stylists stay on existing appointments but cannot be selected for new bookings.</p>
                    </div>
                    {archivedStylists.length > 0 ? (
                        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                            {archivedStylists.map((stylist) => (
                                <article className="rounded-3xl border border-border bg-muted/40 p-5" key={stylist.id}>
                                    <h3 className="text-base font-semibold text-foreground">{stylist.name}</h3>
                                    <p className="mt-1 text-sm text-subtle">{stylist.specialization}</p>
                                    <p className="mt-4 text-sm text-subtle">{stylist.phone}</p>
                                    <div className="mt-5 flex items-center justify-between gap-3 border-t border-border pt-4">
                                        <Link className="text-sm font-medium text-brand hover:underline" href={`/stylists/${stylist.id}/edit`}>Edit</Link>
                                        <form action={`/stylists/${stylist.id}/unarchive`} method="post">
                                            <CsrfField />
                                            <input name="_method" type="hidden" value="PATCH" />
                                            <button className="text-sm font-medium text-brand hover:underline" type="submit">Unarchive</button>
                                        </form>
                                    </div>
                                </article>
                            ))}
                        </div>
                    ) : (
                        <p className="rounded-2xl border border-dashed border-border bg-surface px-5 py-6 text-sm text-subtle">There are no archived stylists.</p>
                    )}
                </section>
            </div>
        </AppLayout>
    );
}
