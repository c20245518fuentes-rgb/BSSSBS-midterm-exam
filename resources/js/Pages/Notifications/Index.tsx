import { Link, router } from '@inertiajs/react';
import AppLayout from '../../Components/AppLayout';
import { Pagination } from '../../Components/FormFields';
import type { Paginator } from '../../types';

type NotificationItem = {
    id: string;
    data: {
        title: string;
        message: string;
        url: string;
    };
    read_at: string | null;
    created_at: string;
};

type Props = {
    notifications: Paginator<NotificationItem>;
    unreadCount: number;
};

export default function NotificationsIndex({ notifications, unreadCount }: Props) {
    return (
        <AppLayout title="Notifications">
            <div className="space-y-6">
                <section className="flex flex-col gap-4 rounded-3xl bg-gradient-to-r from-[#5f4549] via-[#76575d] to-[#8b6a64] p-6 text-white shadow-soft sm:flex-row sm:items-end sm:justify-between sm:p-8">
                    <div>
                        <p className="text-xs font-medium uppercase tracking-[0.22em] text-white/75">Updates</p>
                        <h1 className="mt-2 text-3xl font-semibold tracking-tight">Notifications</h1>
                        <p className="mt-2 text-sm text-white/80">{unreadCount} unread notification{unreadCount === 1 ? '' : 's'}.</p>
                    </div>
                    {unreadCount > 0 && (
                        <button className="inline-flex h-10 items-center justify-center rounded-xl bg-surface px-4 text-sm font-medium text-brand transition hover:bg-brand-soft" onClick={() => router.patch('/notifications/read-all')} type="button">
                            Mark all as read
                        </button>
                    )}
                </section>

                <section className="space-y-3">
                    {notifications.data.map((notification) => (
                        <article className={`rounded-2xl border border-border p-5 shadow-sm ${notification.read_at ? 'bg-surface' : 'bg-brand-soft/40'}`} key={notification.id}>
                            <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                                <div>
                                    <div className="flex items-center gap-2">
                                        {!notification.read_at && <span aria-label="Unread" className="size-2 rounded-full bg-brand" />}
                                        <h2 className="font-semibold text-foreground">{notification.data.title}</h2>
                                    </div>
                                    <p className="mt-1 text-sm text-subtle">{notification.data.message}</p>
                                    <p className="mt-2 text-xs text-subtle">{new Date(notification.created_at).toLocaleString()}</p>
                                </div>
                                <div className="flex shrink-0 gap-2">
                                    <Link className="inline-flex h-9 items-center rounded-full border border-border bg-surface px-3 text-xs font-medium transition hover:bg-muted" href={notification.data.url}>View appointments</Link>
                                    {!notification.read_at && (
                                        <button className="inline-flex h-9 items-center rounded-full border border-border bg-surface px-3 text-xs font-medium transition hover:bg-muted" onClick={() => router.patch(`/notifications/${notification.id}/read`, {}, { preserveScroll: true })} type="button">
                                            Mark read
                                        </button>
                                    )}
                                </div>
                            </div>
                        </article>
                    ))}
                    {notifications.data.length === 0 && (
                        <div className="rounded-3xl border border-dashed border-border bg-surface px-6 py-14 text-center">
                            <h2 className="text-base font-semibold">You’re all caught up</h2>
                            <p className="mt-1 text-sm text-subtle">Appointment updates and reminders will appear here.</p>
                        </div>
                    )}
                </section>
                <Pagination currentPage={notifications.current_page} lastPage={notifications.last_page} path={notifications.path} />
            </div>
        </AppLayout>
    );
}
