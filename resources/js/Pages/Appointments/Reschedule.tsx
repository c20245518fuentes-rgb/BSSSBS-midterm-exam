import { Link } from '@inertiajs/react';
import AppLayout from '../../Components/AppLayout';
import AvailabilityPicker from '../../Components/AvailabilityPicker';
import { CsrfField, FieldError } from '../../Components/FormFields';
import type { Service, Stylist } from '../../types';

type Props = {
    appointment: {
        id: number;
        stylist_id: number;
        service_id: number;
        appointment_date: string;
        appointment_time: string;
    };
    stylists: Pick<Stylist, 'id' | 'name' | 'specialization'>[];
    services: Pick<Service, 'id' | 'name' | 'duration_min' | 'price'>[];
    minDate: string;
    maxDate: string;
};

export default function RescheduleAppointment({ appointment, stylists, services, minDate, maxDate }: Props) {
    const initialSlot = `${appointment.appointment_date}T${appointment.appointment_time}`;

    return (
        <AppLayout title="Reschedule appointment">
            <div className="mx-auto max-w-4xl space-y-6">
                <Link className="inline-flex items-center gap-2 text-sm font-medium text-subtle transition hover:text-foreground" href="/appointments">← Back to appointments</Link>
                <section className="overflow-hidden rounded-3xl border border-border bg-surface shadow-card">
                    <div className="border-b border-border bg-linear-to-r from-[#5f4549] to-[#76575d] px-5 py-5 text-white sm:px-6">
                        <p className="text-xs font-medium uppercase tracking-[0.2em] text-white/75">Appointment update</p>
                        <h1 className="mt-1 text-2xl font-semibold tracking-tight">Reschedule your appointment</h1>
                        <p className="mt-1 text-sm text-white/80">Choose an available slot at least 24 hours before your current appointment.</p>
                    </div>
                    <form action={`/appointments/${appointment.id}/reschedule`} className="space-y-5 p-5 sm:p-6" method="post">
                        <CsrfField />
                        <input name="_method" type="hidden" value="PATCH" />
                        <AvailabilityPicker
                            ignoreAppointmentId={appointment.id}
                            initialDate={appointment.appointment_date}
                            initialServiceId={appointment.service_id}
                            initialSlot={initialSlot}
                            initialStylistId={appointment.stylist_id}
                            maxDate={maxDate}
                            minDate={minDate}
                            services={services}
                            stylists={stylists}
                        />
                        <FieldError name="appointment_datetime" />
                        <FieldError name="appointment" />
                        <div className="flex flex-col-reverse justify-end gap-2 border-t border-border bg-muted/40 px-5 py-4 sm:flex-row sm:px-6">
                            <Link className="inline-flex h-11 items-center justify-center rounded-xl border border-border bg-surface px-4 text-sm font-medium transition hover:bg-muted" href="/appointments">Cancel</Link>
                            <button className="inline-flex h-11 items-center justify-center rounded-xl bg-brand px-5 text-sm font-medium text-white shadow-sm transition hover:bg-brand-dark" type="submit">Save new time</button>
                        </div>
                    </form>
                </section>
            </div>
        </AppLayout>
    );
}
