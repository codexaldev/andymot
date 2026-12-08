import { CheckCheck } from 'lucide-react';
import { InputError } from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import {
    EXTERIOR_CONDITION_TAG_LABELS,
    INSPECTION_CHECKLIST_LABELS,
    INSPECTION_ITEM_STATUS_LABELS,
} from '@/lib/labels';
import { cn } from '@/lib/utils';
import type {
    ExteriorConditionTagCode,
    InspectionChecklistKey,
    InspectionChecklistMap,
    InspectionItemStatusCode,
} from '@/types';

export const INSPECTION_CHECKLIST_KEYS: readonly InspectionChecklistKey[] = [
    'spare_tire',
    'jack_and_wrench',
    'canopy_roof',
    'windshield',
    'wiper',
    'doors_curtains',
    'mirrors',
    'radio_speakers',
    'battery',
    'gas_tank_valve',
    'ownership_card_soat',
];

export const INSPECTION_STATUS_OPTIONS: readonly InspectionItemStatusCode[] = [
    'ok',
    'damaged',
    'missing',
    'not_applicable',
];

export const EXTERIOR_TAG_OPTIONS: readonly ExteriorConditionTagCode[] = [
    'good_condition',
    'scratches',
    'dents',
    'broken_glass',
    'torn_canopy',
    'damaged_lights',
    'missing_trim',
    'rust_corrosion',
    'oil_leak',
];

export function createDefaultInspectionChecklist(
    usesGas = false,
): InspectionChecklistMap {
    return {
        spare_tire: 'ok',
        jack_and_wrench: 'ok',
        canopy_roof: 'ok',
        windshield: 'ok',
        wiper: 'ok',
        doors_curtains: 'ok',
        mirrors: 'ok',
        radio_speakers: 'not_applicable',
        battery: 'ok',
        gas_tank_valve: usesGas ? 'ok' : 'not_applicable',
        ownership_card_soat: 'ok',
    };
}

type InspectionChecklistFieldsProps = {
    checklist: InspectionChecklistMap;
    exteriorTags: ExteriorConditionTagCode[];
    exteriorNotes: string;
    valuablesNotes: string;
    disabled?: boolean;
    usesGas?: boolean;
    idPrefix: string;
    onChecklistChange: (
        key: InspectionChecklistKey,
        value: InspectionItemStatusCode,
    ) => void;
    onMarkAllOk: () => void;
    onToggleExteriorTag: (tag: ExteriorConditionTagCode) => void;
    onExteriorNotesChange: (value: string) => void;
    onValuablesNotesChange: (value: string) => void;
    errors?: {
        exterior_notes?: string;
        valuables_notes?: string;
    };
};

function statusActiveStyles(status: InspectionItemStatusCode): string {
    switch (status) {
        case 'ok':
            return 'border-emerald-600 bg-emerald-600 text-white shadow-xs';
        case 'damaged':
            return 'border-amber-600 bg-amber-600 text-white shadow-xs';
        case 'missing':
            return 'border-destructive bg-destructive text-white shadow-xs';
        case 'not_applicable':
            return 'border-slate-600 bg-slate-600 text-white shadow-xs';
    }
}

export function InspectionChecklistFields({
    checklist,
    exteriorTags,
    exteriorNotes,
    valuablesNotes,
    disabled = false,
    usesGas = false,
    idPrefix,
    onChecklistChange,
    onMarkAllOk,
    onToggleExteriorTag,
    onExteriorNotesChange,
    onValuablesNotesChange,
    errors,
}: InspectionChecklistFieldsProps) {
    return (
        <div className="space-y-6">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <p className="text-sm font-semibold text-foreground">
                        Checklist de recepción Bajaj 3 ruedas (11 ítems)
                    </p>
                    <p className="text-xs text-muted-foreground">
                        Toca el estado real de cada componente al recibir la
                        mototaxi.
                        {usesGas
                            ? ' Unidad a gas: verifica tanque y válvula GLP/GNV.'
                            : ''}
                    </p>
                </div>
                {!disabled && (
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        className="min-h-11 sm:min-h-9"
                        onClick={onMarkAllOk}
                    >
                        <CheckCheck className="size-4" />
                        Marcar todo OK
                    </Button>
                )}
            </div>

            <div className="grid gap-3 md:grid-cols-2">
                {INSPECTION_CHECKLIST_KEYS.map((key) => {
                    const currentValue = checklist[key];

                    return (
                        <fieldset
                            key={key}
                            disabled={disabled}
                            className="rounded-lg border bg-card p-3"
                        >
                            <legend className="px-1 text-xs font-semibold text-foreground">
                                {INSPECTION_CHECKLIST_LABELS[key]}
                            </legend>
                            <div className="mt-2 grid grid-cols-4 gap-1.5">
                                {INSPECTION_STATUS_OPTIONS.map((option) => {
                                    const radioId = `${idPrefix}-${key}-${option}`;
                                    const isSelected = currentValue === option;

                                    return (
                                        <div key={option}>
                                            <input
                                                type="radio"
                                                id={radioId}
                                                name={`${idPrefix}_${key}`}
                                                value={option}
                                                checked={isSelected}
                                                disabled={disabled}
                                                onChange={() =>
                                                    onChecklistChange(
                                                        key,
                                                        option,
                                                    )
                                                }
                                                className="peer sr-only"
                                            />
                                            <label
                                                htmlFor={radioId}
                                                className={cn(
                                                    'flex min-h-11 cursor-pointer items-center justify-center rounded-md border px-2 py-1.5 text-center text-xs font-medium transition-colors peer-focus-visible:ring-2 peer-focus-visible:ring-ring peer-focus-visible:ring-offset-1 sm:min-h-9',
                                                    isSelected
                                                        ? statusActiveStyles(
                                                              option,
                                                          )
                                                        : 'border-input bg-background text-muted-foreground hover:bg-muted hover:text-foreground',
                                                    disabled &&
                                                        'cursor-default opacity-80',
                                                )}
                                            >
                                                {
                                                    INSPECTION_ITEM_STATUS_LABELS[
                                                        option
                                                    ]
                                                }
                                            </label>
                                        </div>
                                    );
                                })}
                            </div>
                        </fieldset>
                    );
                })}
            </div>

            <fieldset disabled={disabled} className="space-y-2.5">
                <legend className="text-sm font-semibold text-foreground">
                    Etiquetas de estado exterior / carrocería
                </legend>
                <div className="flex flex-wrap gap-2">
                    {EXTERIOR_TAG_OPTIONS.map((tag) => {
                        const checked = exteriorTags.includes(tag);
                        const checkboxId = `${idPrefix}-tag-${tag}`;

                        return (
                            <div key={tag}>
                                <input
                                    type="checkbox"
                                    id={checkboxId}
                                    checked={checked}
                                    disabled={disabled}
                                    onChange={() => onToggleExteriorTag(tag)}
                                    className="peer sr-only"
                                />
                                <label
                                    htmlFor={checkboxId}
                                    className={cn(
                                        'inline-flex min-h-11 cursor-pointer items-center rounded-full border px-3.5 py-1.5 text-xs font-medium transition-colors peer-focus-visible:ring-2 peer-focus-visible:ring-ring peer-focus-visible:ring-offset-1 sm:min-h-9',
                                        checked
                                            ? tag === 'good_condition'
                                                ? 'border-emerald-600 bg-emerald-600 text-white'
                                                : 'border-primary bg-primary text-primary-foreground'
                                            : 'border-input bg-background text-muted-foreground hover:bg-muted hover:text-foreground',
                                        disabled && 'cursor-default opacity-80',
                                    )}
                                >
                                    {EXTERIOR_CONDITION_TAG_LABELS[tag]}
                                </label>
                            </div>
                        );
                    })}
                </div>
            </fieldset>

            <div className="grid gap-4 md:grid-cols-2">
                <div className="space-y-1.5">
                    <Label htmlFor={`${idPrefix}-exterior-notes`}>
                        Observaciones de carrocería y daños previos
                    </Label>
                    <Textarea
                        id={`${idPrefix}-exterior-notes`}
                        name="exterior_notes"
                        rows={3}
                        disabled={disabled}
                        value={exteriorNotes}
                        onChange={(e) => onExteriorNotesChange(e.target.value)}
                        placeholder="Ej.: Rayón en guardafango delantero, cortina lateral derecha con cierre suelto..."
                        className="text-base sm:text-sm"
                        aria-invalid={Boolean(errors?.exterior_notes)}
                    />
                    <InputError message={errors?.exterior_notes} />
                </div>

                <div className="space-y-1.5">
                    <Label htmlFor={`${idPrefix}-valuables-notes`}>
                        Pertenencias / observaciones de cabina
                    </Label>
                    <Textarea
                        id={`${idPrefix}-valuables-notes`}
                        name="valuables_notes"
                        rows={3}
                        disabled={disabled}
                        value={valuablesNotes}
                        onChange={(e) => onValuablesNotesChange(e.target.value)}
                        placeholder="Ej.: Sin objetos de valor declarados; deja herramienta básica..."
                        className="text-base sm:text-sm"
                        aria-invalid={Boolean(errors?.valuables_notes)}
                    />
                    <InputError message={errors?.valuables_notes} />
                </div>
            </div>
        </div>
    );
}
