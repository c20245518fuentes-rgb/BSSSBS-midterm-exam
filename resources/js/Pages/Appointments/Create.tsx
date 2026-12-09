import { Link, usePage } from '@inertiajs/react';
import AppLayout from '../../Components/AppLayout';
import AvailabilityPicker from '../../Components/AvailabilityPicker';
import { CsrfField, FieldError } from '../../Components/FormFields';
import type { Client, Service, SharedPageProps, Stylist } from '../../types';

type Props = {
    stylists: Pick<Stylist, 'id' | 'name' | 'specialization'>[];
    services: Pick<Service, 'id' | 'name' | 'duration_min' | 'price'>[];
    clients: Pick<Client, 'id' | 'name' | 'phone'>[];
    isStudio: boolean;
    minAppointmentDateTime: string;
    maxAppointmentDateTime: string;
};

export default function CreateAppointment({
    stylists,
    services,
    clients,
    isStudio,
    minAppointmentDateTime,
    maxAppointmentDateTime,
}: Props) {
    const { old } = usePage<SharedPageProps>().props;
    const oldDateTime = old.appointment_datetime?.replace(' ', 'T') ?? '';
    const initialDate = oldDateTime.slice(0, 10) || minAppointmentDateTime.slice(0, 10);
    const initialSlot = oldDateTime.slice(0, 16);

    return (
        <AppLayout title="Book appointment">
            <div className="mx-auto max-w-4xl space-y-6">
                <Link className="inline-flex items-center gap-2 text-sm font-medium text-subtle transition hover:text-foreground" href="/appointments">← Back to appointments</Link>
                <section className="overflow-hidden rounded-3xl border border-border bg-surface shadow-card">
                    <div className="border-b border-border bg-linear-to-r from-[#5f4549] to-[#76575d] px-5 py-5 text-white sm:px-6">
                        <p className="text-xs font-medium uppercase tracking-[0.2em] text-white/75">Online booking</p>
                        <h1 className="mt-1 text-2xl font-semibold tracking-tight">Book an appointment</h1>
                        <p className="mt-1 text-sm text-white/80">Choose a stylist, service, and a time that works for you.</p>
                    </div>
                    <form action="/appointments" method="post">
                        <CsrfField />
                        <div className="grid gap-5 p-5 sm:grid-cols-2 sm:p-6">
                            {isStudio && (
                                <label className="block text-sm font-medium text-foreground" htmlFor="client_id">Client
                                    <select className="mt-2 block h-11 w-full rounded-xl border border-border bg-surface px-4 text-sm shadow-sm focus:border-brand focus:outline-none focus:ring-4 focus:ring-brand/10" defaultValue={old.client_id ?? ''} id="client_id" name="client_id" required>
                                        <option value="">Select a client</option>
                                        {clients.map((client) => <option key={client.id} value={client.id}>{client.name} · {client.phone}</option>)}
                                    </select>
                                    <FieldError name="client_id" />
                                </label>
                            )}
                            <div className="sm:col-span-2">
                                <AvailabilityPicker
                                    initialDate={initialDate}
                                    initialServiceId={Number(old.service_id) || undefined}
                                    initialSlot={initialSlot}
                                    initialStylistId={Number(old.stylist_id) || undefined}
                                    maxDate={maxAppointmentDateTime.slice(0, 10)}
                                    minDate={minAppointmentDateTime.slice(0, 10)}
                                    services={services}
                                    stylists={stylists}
                                />
                            </div>
                            <FieldError name="appointment_datetime" />
                            <FieldError name="recurrence_frequency" />
                            <label className="block text-sm font-medium text-foreground" htmlFor="recurrence_frequency">Repeat booking
                                <select className="mt-2 block h-11 w-full rounded-xl border border-border bg-surface px-4 text-sm shadow-sm focus:border-brand focus:outline-none focus:ring-4 focus:ring-brand/10" defaultValue={old.recurrence_frequency ?? 'none'} id="recurrence_frequency" name="recurrence_frequency">
                                    <option value="none">Does not repeat</option>
                                    <option value="weekly">Weekly for up to 3 months</option>
                                    <option value="monthly">Monthly for up to 3 months</option>
                                </select>
                            </label>
                            {isStudio && (
                                <label className="block text-sm font-medium text-foreground" htmlFor="status">Status
                                    <select className="mt-2 block h-11 w-full rounded-xl border border-border bg-surface px-4 text-sm shadow-sm focus:border-brand focus:outline-none focus:ring-4 focus:ring-brand/10" defaultValue={old.status ?? 'Scheduled'} id="status" name="status">
                                        <option value="Scheduled">Scheduled</option>
                                        <option value="Cancelled">Cancelled</option>
                                    </select>
                                </label>
                            )}
                        </div>
                        <div className="mx-5 mb-5 rounded-2xl border border-border bg-background px-4 py-4 text-sm text-subtle sm:mx-6">
                            Available times update for the selected stylist, service, and date. Bookings run from 8:00 AM to 8:00 PM, and the service must finish by closing time. Repeating bookings create separate appointments and invoices for up to three months.
                        </div>
                        <div className="flex flex-col-reverse justify-end gap-2 border-t border-border bg-muted/40 px-5 py-4 sm:flex-row sm:px-6">
                            <Link className="inline-flex h-11 items-center justify-center rounded-xl border border-border bg-surface px-4 text-sm font-medium transition hover:bg-muted" href="/appointments">Cancel</Link>
                            <button className="inline-flex h-11 items-center justify-center rounded-xl bg-brand px-5 text-sm font-medium text-white shadow-sm transition hover:bg-brand-dark" type="submit">Confirm booking</button>
                        </div>
                    </form>
                </section>
            </div>
        </AppLayout>
    );
}
