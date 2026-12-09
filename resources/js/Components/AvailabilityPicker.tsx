import { useEffect, useState } from 'react';
import { FieldError, formatMoney } from './FormFields';
import type { Service, Stylist } from '../types';

type Props = {
    stylists: Pick<Stylist, 'id' | 'name' | 'specialization'>[];
    services: Pick<Service, 'id' | 'name' | 'duration_min' | 'price'>[];
    initialDate: string;
    initialSlot?: string;
    initialStylistId?: number;
    initialServiceId?: number;
    ignoreAppointmentId?: number;
    minDate: string;
    maxDate: string;
};

type AvailableSlots = { slots: string[] };

export default function AvailabilityPicker({
    stylists,
    services,
    initialDate,
    initialSlot = '',
    initialStylistId,
    initialServiceId,
    ignoreAppointmentId,
    minDate,
    maxDate,
}: Props) {
    const [stylistId, setStylistId] = useState(String(initialStylistId ?? ''));
    const [serviceId, setServiceId] = useState(String(initialServiceId ?? ''));
    const [date, setDate] = useState(initialDate);
    const [selectedSlot, setSelectedSlot] = useState(initialSlot);
    const [slots, setSlots] = useState<string[]>([]);
    const [isLoading, setIsLoading] = useState(false);
    const [availabilityError, setAvailabilityError] = useState<string | null>(null);

    useEffect(() => {
        if (!stylistId || !serviceId || !date) {
            setSlots([]);
            setSelectedSlot('');
            return;
        }

        const controller = new AbortController();
        const query = new URLSearchParams({
            stylist_id: stylistId,
            service_id: serviceId,
            date,
        });
        if (ignoreAppointmentId !== undefined) {
            query.set('ignore_appointment_id', String(ignoreAppointmentId));
        }

        setIsLoading(true);
        setAvailabilityError(null);
        fetch(`/appointments/availability?${query}`, {
            headers: { Accept: 'application/json' },
            signal: controller.signal,
        })
            .then(async (response) => {
                if (!response.ok) {
                    throw new Error('Could not load available times. Please try again.');
                }

                return await response.json() as AvailableSlots;
            })
            .then(({ slots: availableSlots }) => {
                setSlots(availableSlots);
                setSelectedSlot((current) => {
                    if (availableSlots.includes(current)) {
                        return current;
                    }

                    return availableSlots.includes(initialSlot) ? initialSlot : '';
                });
            })
            .catch((error: unknown) => {
                if (error instanceof DOMException && error.name === 'AbortError') {
                    return;
                }

                setSlots([]);
                setSelectedSlot('');
                setAvailabilityError(error instanceof Error ? error.message : 'Could not load available times.');
            })
            .finally(() => {
                if (!controller.signal.aborted) {
                    setIsLoading(false);
                }
            });

        return () => controller.abort();
    }, [date, ignoreAppointmentId, initialSlot, serviceId, stylistId]);

    return (
        <div className="grid gap-5 sm:grid-cols-2">
            <label className="block text-sm font-medium text-foreground" htmlFor="stylist_id">Stylist
                <select className="mt-2 block h-11 w-full rounded-xl border border-border bg-surface px-4 text-sm shadow-sm focus:border-brand focus:outline-none focus:ring-4 focus:ring-brand/10" id="stylist_id" name="stylist_id" onChange={(event) => setStylistId(event.target.value)} required value={stylistId}>
                    <option value="">Select a stylist</option>
                    {stylists.map((stylist) => <option key={stylist.id} value={stylist.id}>{stylist.name} · {stylist.specialization}</option>)}
                </select>
                <FieldError name="stylist_id" />
            </label>
            <label className="block text-sm font-medium text-foreground" htmlFor="service_id">Service
                <select className="mt-2 block h-11 w-full rounded-xl border border-border bg-surface px-4 text-sm shadow-sm focus:border-brand focus:outline-none focus:ring-4 focus:ring-brand/10" id="service_id" name="service_id" onChange={(event) => setServiceId(event.target.value)} required value={serviceId}>
                    <option value="">Select a service</option>
                    {services.map((service) => <option key={service.id} value={service.id}>{service.name} · {service.duration_min} min · {formatMoney(service.price)}</option>)}
                </select>
                <FieldError name="service_id" />
            </label>
            <label className="block text-sm font-medium text-foreground" htmlFor="appointment_date">Date
                <input className="mt-2 block h-11 w-full rounded-xl border border-border bg-surface px-4 text-sm shadow-sm focus:border-brand focus:outline-none focus:ring-4 focus:ring-brand/10" id="appointment_date" max={maxDate} min={minDate} onChange={(event) => setDate(event.target.value)} required type="date" value={date} />
            </label>
            <label className="block text-sm font-medium text-foreground" htmlFor="appointment_datetime">Available time
                <select className="mt-2 block h-11 w-full rounded-xl border border-border bg-surface px-4 text-sm shadow-sm focus:border-brand focus:outline-none focus:ring-4 focus:ring-brand/10" id="appointment_datetime" name="appointment_datetime" onChange={(event) => setSelectedSlot(event.target.value)} required value={selectedSlot}>
                    <option value="">{isLoading ? 'Loading times…' : slots.length > 0 ? 'Select an available time' : 'No available times'}</option>
                    {slots.map((slot) => <option key={slot} value={slot}>{formatSlot(slot)}</option>)}
                </select>
                {availabilityError && <span className="mt-1.5 block text-xs font-medium text-danger" role="alert">{availabilityError}</span>}
            </label>
        </div>
    );
}

function formatSlot(slot: string): string {
    const time = slot.split('T')[1];
    const [hour, minute] = time.split(':').map(Number);
    const period = hour >= 12 ? 'PM' : 'AM';
    const displayHour = hour % 12 || 12;

    return `${displayHour}:${String(minute).padStart(2, '0')} ${period}`;
}
