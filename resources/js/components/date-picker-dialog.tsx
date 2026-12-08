import { useEffect, useState } from 'react';
import { addDays, formatDayLong, isoDate, today } from '@/lib/format';
import { updateTasks } from '@/lib/tasks';
import { setUi, useUi } from '@/lib/ui-store';
import { Dialog } from '@/ui/overlays';
import { Button, Input } from '@/ui/primitives';

/** Exact due date, time and duration for one or more tasks. */
export function DatePickerDialog() {
    const state = useUi((ui) => ui.datePicker);
    const first = state?.tasks[0];
    const [date, setDate] = useState('');
    const [time, setTime] = useState('');
    const [duration, setDuration] = useState('');

    useEffect(() => {
        if (state) {
            setDate(first?.due_date ?? isoDate(addDays(today(), 1)));
            setTime(first?.due_time ?? '');
            setDuration(first?.duration_minutes ? String(first.duration_minutes) : '');
        }
    }, [state, first]);

    const close = () => setUi({ datePicker: null });
    const submit = () => {
        if (!state) {
            return;
        }
        updateTasks(state.tasks, { due_date: date || null, due_time: date && time ? time : null, duration_minutes: duration ? Number(duration) : null });
        close();
    };

    return (
        <Dialog
            open={!!state}
            onOpenChange={(open) => !open && close()}
            title="Fälligkeit"
            description={date ? formatDayLong(date) : 'Kein Datum'}
            width={360}
            onConfirm={submit}
            footer={
                <>
                    <Button variant="ghost" onClick={close} shortcut="esc">
                        Abbrechen
                    </Button>
                    <Button variant="primary" onClick={submit} shortcut="mod+enter">
                        Übernehmen
                    </Button>
                </>
            }
        >
            <Input label="Datum" type="date" value={date} autoFocus onChange={(event) => setDate(event.target.value)} />
            <Input label="Uhrzeit" type="time" value={time} onChange={(event) => setTime(event.target.value)} hint="Leer lassen für ganztägig." disabled={!date} />
            <Input label="Dauer in Minuten" type="number" min={1} max={10080} value={duration} onChange={(event) => setDuration(event.target.value)} placeholder="30" />
        </Dialog>
    );
}
