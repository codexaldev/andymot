import { useHttp } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { InputError } from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    BAJAJ_MODEL_SUGGESTIONS,
    DOCUMENT_TYPE_LABELS,
    FUEL_TYPE_LABELS,
} from '@/lib/labels';
import { quickVehicle as serviceOrdersQuickVehicle } from '@/routes/service-orders';
import type {
    FuelTypeCode,
    QuickClientOption,
    VehicleLookupItem,
} from '@/types';

type QuickVehicleModalProps = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    clients: QuickClientOption[];
    defaultOwnerId?: string;
    onCreated: (vehicle: VehicleLookupItem) => void;
};

type QuickVehiclePayload = {
    plate: string;
    vin: string;
    engine_number: string;
    brand: string;
    model: string;
    year: string;
    color: string;
    fuel_type: FuelTypeCode;
    current_odometer_km: string;
    current_owner_id: string;
    is_active: boolean;
};

type QuickVehicleResponse = {
    vehicle: VehicleLookupItem;
};

const FUEL_TYPES: FuelTypeCode[] = [
    'gasoline',
    'lpg',
    'cng',
    'dual_lpg',
    'dual_cng',
];

export function QuickVehicleModal({
    open,
    onOpenChange,
    clients,
    defaultOwnerId = '',
    onCreated,
}: QuickVehicleModalProps) {
    const createHttp = useHttp<QuickVehiclePayload, QuickVehicleResponse>({
        plate: '',
        vin: '',
        engine_number: '',
        brand: 'Bajaj',
        model: 'Torito RE 4T',
        year: String(new Date().getFullYear()),
        color: '',
        fuel_type: 'dual_lpg',
        current_odometer_km: '0',
        current_owner_id: defaultOwnerId,
        is_active: true,
    });

    function handleSubmit(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();

        createHttp.transform((data) => ({
            ...data,
            current_owner_id:
                data.current_owner_id === 'none' ? '' : data.current_owner_id,
        }));

        void createHttp
            .post(serviceOrdersQuickVehicle.url(), {
                onSuccess: (response) => {
                    onCreated(response.vehicle);
                    createHttp.reset();
                    createHttp.clearErrors();
                    onOpenChange(false);
                },
            })
            .catch(() => {
                // Validation errors are populated in createHttp.errors.
            });
    }

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[92vh] overflow-y-auto sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>Alta rápida de mototaxi Bajaj</DialogTitle>
                    <DialogDescription>
                        Si la unidad no tiene placa todavía, ingresa al menos el
                        VIN/chasis o el número de motor.
                    </DialogDescription>
                </DialogHeader>

                <form onSubmit={handleSubmit} className="space-y-4" noValidate>
                    <div className="grid gap-3 sm:grid-cols-3">
                        <div className="space-y-1.5">
                            <Label htmlFor="quick_vehicle_plate">Placa</Label>
                            <Input
                                id="quick_vehicle_plate"
                                name="plate"
                                autoCorrect="off"
                                autoCapitalize="characters"
                                spellCheck={false}
                                value={createHttp.data.plate}
                                onChange={(e) =>
                                    createHttp.setData(
                                        'plate',
                                        e.target.value.toUpperCase(),
                                    )
                                }
                                placeholder="B1-4821"
                                className="min-h-11 font-mono text-base uppercase sm:min-h-9 sm:text-sm"
                                aria-invalid={Boolean(createHttp.errors.plate)}
                            />
                            <InputError message={createHttp.errors.plate} />
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="quick_vehicle_vin">
                                VIN / Chasis
                            </Label>
                            <Input
                                id="quick_vehicle_vin"
                                name="vin"
                                autoCorrect="off"
                                autoCapitalize="characters"
                                spellCheck={false}
                                value={createHttp.data.vin}
                                onChange={(e) =>
                                    createHttp.setData(
                                        'vin',
                                        e.target.value.toUpperCase(),
                                    )
                                }
                                placeholder="MD2A45AZ..."
                                className="min-h-11 font-mono text-base uppercase sm:min-h-9 sm:text-sm"
                                aria-invalid={Boolean(createHttp.errors.vin)}
                            />
                            <InputError message={createHttp.errors.vin} />
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="quick_vehicle_engine">
                                N° de motor
                            </Label>
                            <Input
                                id="quick_vehicle_engine"
                                name="engine_number"
                                autoCorrect="off"
                                autoCapitalize="characters"
                                spellCheck={false}
                                value={createHttp.data.engine_number}
                                onChange={(e) =>
                                    createHttp.setData(
                                        'engine_number',
                                        e.target.value.toUpperCase(),
                                    )
                                }
                                placeholder="AZZW..."
                                className="min-h-11 font-mono text-base uppercase sm:min-h-9 sm:text-sm"
                                aria-invalid={Boolean(
                                    createHttp.errors.engine_number,
                                )}
                            />
                            <InputError
                                message={createHttp.errors.engine_number}
                            />
                        </div>
                    </div>

                    <div className="grid gap-3 sm:grid-cols-2">
                        <div className="space-y-1.5">
                            <Label htmlFor="quick_vehicle_model">
                                Modelo Bajaj{' '}
                                <span
                                    aria-hidden="true"
                                    className="text-destructive"
                                >
                                    *
                                </span>
                            </Label>
                            <Input
                                id="quick_vehicle_model"
                                name="model"
                                list="quick-bajaj-models"
                                value={createHttp.data.model}
                                onChange={(e) =>
                                    createHttp.setData('model', e.target.value)
                                }
                                placeholder="Torito RE 4T"
                                className="min-h-11 text-base sm:min-h-9 sm:text-sm"
                                aria-invalid={Boolean(createHttp.errors.model)}
                                required
                            />
                            <datalist id="quick-bajaj-models">
                                {BAJAJ_MODEL_SUGGESTIONS.map((item) => (
                                    <option key={item} value={item} />
                                ))}
                            </datalist>
                            <InputError message={createHttp.errors.model} />
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="quick_vehicle_fuel">
                                Sistema de combustible{' '}
                                <span
                                    aria-hidden="true"
                                    className="text-destructive"
                                >
                                    *
                                </span>
                            </Label>
                            <Select
                                value={createHttp.data.fuel_type}
                                onValueChange={(value) =>
                                    createHttp.setData(
                                        'fuel_type',
                                        value as FuelTypeCode,
                                    )
                                }
                            >
                                <SelectTrigger
                                    id="quick_vehicle_fuel"
                                    className="min-h-11 sm:min-h-9"
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {FUEL_TYPES.map((fuel) => (
                                        <SelectItem key={fuel} value={fuel}>
                                            {FUEL_TYPE_LABELS[fuel]}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError message={createHttp.errors.fuel_type} />
                        </div>
                    </div>

                    <div className="grid gap-3 sm:grid-cols-3">
                        <div className="space-y-1.5">
                            <Label htmlFor="quick_vehicle_color">Color</Label>
                            <Input
                                id="quick_vehicle_color"
                                name="color"
                                value={createHttp.data.color}
                                onChange={(e) =>
                                    createHttp.setData('color', e.target.value)
                                }
                                placeholder="Azul / Rojo"
                                className="min-h-11 text-base sm:min-h-9 sm:text-sm"
                            />
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="quick_vehicle_year">Año</Label>
                            <Input
                                id="quick_vehicle_year"
                                name="year"
                                inputMode="numeric"
                                value={createHttp.data.year}
                                onChange={(e) =>
                                    createHttp.setData('year', e.target.value)
                                }
                                className="min-h-11 font-mono text-base sm:min-h-9 sm:text-sm"
                            />
                            <InputError message={createHttp.errors.year} />
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="quick_vehicle_km">
                                Odómetro (km)
                            </Label>
                            <Input
                                id="quick_vehicle_km"
                                name="current_odometer_km"
                                inputMode="numeric"
                                value={createHttp.data.current_odometer_km}
                                onChange={(e) =>
                                    createHttp.setData(
                                        'current_odometer_km',
                                        e.target.value,
                                    )
                                }
                                className="min-h-11 font-mono text-base sm:min-h-9 sm:text-sm"
                            />
                            <InputError
                                message={createHttp.errors.current_odometer_km}
                            />
                        </div>
                    </div>

                    <div className="space-y-1.5">
                        <Label htmlFor="quick_vehicle_owner">
                            Propietario inicial (opcional)
                        </Label>
                        <Select
                            value={createHttp.data.current_owner_id || 'none'}
                            onValueChange={(value) =>
                                createHttp.setData(
                                    'current_owner_id',
                                    value === 'none' ? '' : value,
                                )
                            }
                        >
                            <SelectTrigger
                                id="quick_vehicle_owner"
                                className="min-h-11 sm:min-h-9"
                            >
                                <SelectValue placeholder="Seleccionar cliente..." />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="none">
                                    Sin asignar todavía
                                </SelectItem>
                                {clients.map((client) => (
                                    <SelectItem
                                        key={client.id}
                                        value={String(client.id)}
                                    >
                                        {client.full_name} (
                                        {
                                            DOCUMENT_TYPE_LABELS[
                                                client.document_type
                                            ]
                                        }{' '}
                                        {client.document_number})
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <InputError
                            message={createHttp.errors.current_owner_id}
                        />
                    </div>

                    <DialogFooter className="gap-2">
                        <DialogClose asChild>
                            <Button
                                type="button"
                                variant="outline"
                                className="min-h-11 sm:min-h-9"
                            >
                                Cancelar
                            </Button>
                        </DialogClose>
                        <Button
                            type="submit"
                            className="min-h-11 sm:min-h-9"
                            disabled={createHttp.processing}
                        >
                            {createHttp.processing
                                ? 'Guardando...'
                                : 'Guardar y seleccionar mototaxi'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
