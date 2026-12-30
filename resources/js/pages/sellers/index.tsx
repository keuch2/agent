import { Form, Head, router } from '@inertiajs/react';
import { Contact, Pencil, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import SellerController from '@/actions/App/Http/Controllers/Portal/SellerController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { NativeSelect } from '@/components/native-select';
import { EmptyState } from '@/components/portal/empty-state';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type Hours = { dias: number[]; desde: string; hasta: string };

type Seller = {
    id: number;
    nombre: string;
    email: string | null;
    whatsapp: string | null;
    horario: Hours | null;
    usuario_id: number | null;
    activo: boolean;
};

type Rule = {
    id: number;
    orden: number;
    nombre: string;
    tema: string;
    pais: string;
    campo: string;
    valores: string[];
    vendedores: number[];
    activo: boolean;
};

type Choice = { value: string | number; label: string };

type Props = {
    sellers: Seller[];
    rules: Rule[];
    topics: Choice[];
    fields: Choice[];
    users: Choice[];
};

const DAYS = ['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'];

const TEXTAREA =
    'w-full rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 md:text-sm dark:bg-input/30';

function Hidden({ name, on }: { name: string; on: boolean }) {
    return <input type="hidden" name={name} value={on ? '1' : '0'} />;
}

function hoursText(hours: Hours | null): string {
    if (hours === null) {
        return 'Siempre';
    }

    return `${hours.dias.map((d) => DAYS[d - 1]).join(', ') || 'Ningún día'} de ${hours.desde} a ${hours.hasta}`;
}

function SellerDialog({
    seller,
    users,
    open,
    onClose,
}: {
    seller: Seller | null;
    users: Choice[];
    open: boolean;
    onClose: () => void;
}) {
    const action = seller
        ? SellerController.update.form(seller.id)
        : SellerController.store.form();
    const [limited, setLimited] = useState(
        seller !== null && seller.horario !== null,
    );
    const [days, setDays] = useState<number[]>(
        seller?.horario?.dias ?? [1, 2, 3, 4, 5],
    );
    const [active, setActive] = useState(seller?.activo ?? true);

    return (
        <Dialog open={open} onOpenChange={(value) => !value && onClose()}>
            <DialogContent className="max-h-[90vh] overflow-y-auto">
                <DialogHeader>
                    <DialogTitle>
                        {seller ? 'Editar vendedor' : 'Nuevo vendedor'}
                    </DialogTitle>
                    <DialogDescription>
                        Recibe por email y por WhatsApp las conversaciones que
                        el agente le asigna, con los datos de la persona y lo
                        que pidió.
                    </DialogDescription>
                </DialogHeader>
                <Form
                    {...action}
                    options={{ preserveScroll: true }}
                    onSuccess={onClose}
                    className="space-y-4"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="nombre">Nombre</Label>
                                <Input
                                    id="nombre"
                                    name="nombre"
                                    defaultValue={seller?.nombre}
                                    maxLength={100}
                                    required
                                />
                                <InputError message={errors.nombre} />
                            </div>
                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="grid gap-2">
                                    <Label htmlFor="email">Email</Label>
                                    <Input
                                        id="email"
                                        name="email"
                                        type="email"
                                        defaultValue={seller?.email ?? ''}
                                    />
                                    <InputError message={errors.email} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="whatsapp">
                                        WhatsApp, con código de país
                                    </Label>
                                    <Input
                                        id="whatsapp"
                                        name="whatsapp"
                                        inputMode="numeric"
                                        placeholder="595981123456"
                                        defaultValue={seller?.whatsapp ?? ''}
                                    />
                                    <InputError message={errors.whatsapp} />
                                </div>
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="usuario_id">
                                    Usuario del portal (opcional)
                                </Label>
                                <NativeSelect
                                    id="usuario_id"
                                    name="usuario_id"
                                    defaultValue={seller?.usuario_id ?? ''}
                                    options={users}
                                    placeholder="Sin usuario"
                                />
                                <InputError message={errors.usuario_id} />
                            </div>
                            <label className="flex items-center gap-2 text-sm">
                                <Checkbox
                                    checked={limited}
                                    onCheckedChange={(v) =>
                                        setLimited(v === true)
                                    }
                                />
                                Tiene horario (fuera de él no entra en el
                                reparto)
                                <Hidden name="con_horario" on={limited} />
                            </label>
                            {limited && (
                                <div className="space-y-3 pl-6">
                                    <div className="flex flex-wrap gap-3">
                                        {DAYS.map((label, i) => (
                                            <label
                                                key={label}
                                                className="flex items-center gap-1.5 text-sm"
                                            >
                                                <Checkbox
                                                    checked={days.includes(
                                                        i + 1,
                                                    )}
                                                    onCheckedChange={(v) =>
                                                        setDays((current) =>
                                                            v === true
                                                                ? [
                                                                      ...current,
                                                                      i + 1,
                                                                  ]
                                                                : current.filter(
                                                                      (d) =>
                                                                          d !==
                                                                          i + 1,
                                                                  ),
                                                        )
                                                    }
                                                />
                                                {label}
                                            </label>
                                        ))}
                                        {days.map((day) => (
                                            <input
                                                key={day}
                                                type="hidden"
                                                name="dias[]"
                                                value={day}
                                            />
                                        ))}
                                    </div>
                                    <InputError message={errors.dias} />
                                    <div className="flex items-center gap-2 text-sm">
                                        De
                                        <Input
                                            name="desde"
                                            type="time"
                                            defaultValue={
                                                seller?.horario?.desde ??
                                                '08:00'
                                            }
                                            aria-label="Hora de inicio"
                                            className="w-28"
                                        />
                                        a
                                        <Input
                                            name="hasta"
                                            type="time"
                                            defaultValue={
                                                seller?.horario?.hasta ??
                                                '18:00'
                                            }
                                            aria-label="Hora de fin"
                                            className="w-28"
                                        />
                                    </div>
                                    <InputError
                                        message={errors.desde ?? errors.hasta}
                                    />
                                </div>
                            )}
                            <label className="flex items-center gap-2 text-sm">
                                <Checkbox
                                    checked={active}
                                    onCheckedChange={(v) =>
                                        setActive(v === true)
                                    }
                                />
                                Recibe conversaciones
                                <Hidden name="activo" on={active} />
                            </label>
                            <DialogFooter>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={onClose}
                                >
                                    Cancelar
                                </Button>
                                <Button disabled={processing}>
                                    {seller ? 'Guardar' : 'Agregar vendedor'}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

function RuleDialog({
    rule,
    sellers,
    topics,
    fields,
    nextOrder,
    open,
    onClose,
}: {
    rule: Rule | null;
    sellers: Seller[];
    topics: Choice[];
    fields: Choice[];
    nextOrder: number;
    open: boolean;
    onClose: () => void;
}) {
    const action = rule
        ? SellerController.updateRule.form(rule.id)
        : SellerController.storeRule.form();
    const [chosen, setChosen] = useState<number[]>(rule?.vendedores ?? []);
    const [field, setField] = useState(rule?.campo ?? '');
    const [active, setActive] = useState(rule?.activo ?? true);

    return (
        <Dialog open={open} onOpenChange={(value) => !value && onClose()}>
            <DialogContent className="max-h-[90vh] overflow-y-auto">
                <DialogHeader>
                    <DialogTitle>
                        {rule ? 'Editar regla' : 'Nueva regla'}
                    </DialogTitle>
                    <DialogDescription>
                        Si la conversación cumple todas las condiciones que
                        completes, va a uno de estos vendedores, por turno. Las
                        condiciones vacías no se miran.
                    </DialogDescription>
                </DialogHeader>
                <Form
                    {...action}
                    options={{ preserveScroll: true }}
                    onSuccess={onClose}
                    className="space-y-4"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-4 sm:grid-cols-[1fr_6rem]">
                                <div className="grid gap-2">
                                    <Label htmlFor="nombre">Nombre</Label>
                                    <Input
                                        id="nombre"
                                        name="nombre"
                                        defaultValue={rule?.nombre}
                                        placeholder="Mayoristas de Argentina"
                                        maxLength={80}
                                        required
                                    />
                                    <InputError message={errors.nombre} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="orden">Orden</Label>
                                    <Input
                                        id="orden"
                                        name="orden"
                                        type="number"
                                        min={0}
                                        max={999}
                                        defaultValue={rule?.orden ?? nextOrder}
                                        required
                                    />
                                    <InputError message={errors.orden} />
                                </div>
                            </div>
                            {topics.length > 0 && (
                                <div className="grid gap-2">
                                    <Label htmlFor="tema">Tema</Label>
                                    <NativeSelect
                                        id="tema"
                                        name="tema"
                                        defaultValue={rule?.tema ?? ''}
                                        options={topics}
                                        placeholder="Cualquiera"
                                    />
                                    <InputError message={errors.tema} />
                                </div>
                            )}
                            <div className="grid gap-2">
                                <Label htmlFor="pais">
                                    País: código con el que empieza el teléfono
                                </Label>
                                <Input
                                    id="pais"
                                    name="pais"
                                    inputMode="numeric"
                                    defaultValue={rule?.pais}
                                    placeholder="595 (Paraguay), 54 (Argentina)…"
                                    maxLength={4}
                                    className="max-w-xs"
                                />
                                <InputError message={errors.pais} />
                            </div>
                            {fields.length > 0 && (
                                <div className="grid gap-2">
                                    <Label htmlFor="campo">
                                        Dato de la persona
                                    </Label>
                                    <NativeSelect
                                        id="campo"
                                        name="campo"
                                        value={field}
                                        onChange={(e) =>
                                            setField(e.target.value)
                                        }
                                        options={fields}
                                        placeholder="Ninguno"
                                    />
                                    {field !== '' && (
                                        <textarea
                                            name="valores"
                                            rows={3}
                                            defaultValue={rule?.valores.join(
                                                '\n',
                                            )}
                                            placeholder="Valores que coinciden, uno por línea"
                                            aria-label="Valores que coinciden"
                                            className={TEXTAREA}
                                        />
                                    )}
                                    <InputError
                                        message={errors.campo ?? errors.valores}
                                    />
                                </div>
                            )}
                            <fieldset className="grid gap-2">
                                <legend className="mb-1 text-sm font-medium">
                                    Vendedores
                                </legend>
                                <div className="flex flex-wrap gap-x-4 gap-y-2">
                                    {sellers.map((seller) => (
                                        <label
                                            key={seller.id}
                                            className="flex items-center gap-1.5 text-sm"
                                        >
                                            <Checkbox
                                                checked={chosen.includes(
                                                    seller.id,
                                                )}
                                                onCheckedChange={(v) =>
                                                    setChosen((current) =>
                                                        v === true
                                                            ? [
                                                                  ...current,
                                                                  seller.id,
                                                              ]
                                                            : current.filter(
                                                                  (id) =>
                                                                      id !==
                                                                      seller.id,
                                                              ),
                                                    )
                                                }
                                            />
                                            {seller.nombre}
                                        </label>
                                    ))}
                                </div>
                                {chosen.map((id) => (
                                    <input
                                        key={id}
                                        type="hidden"
                                        name="vendedores[]"
                                        value={id}
                                    />
                                ))}
                                <InputError message={errors.vendedores} />
                            </fieldset>
                            <label className="flex items-center gap-2 text-sm">
                                <Checkbox
                                    checked={active}
                                    onCheckedChange={(v) =>
                                        setActive(v === true)
                                    }
                                />
                                Regla activa
                                <Hidden name="activo" on={active} />
                            </label>
                            <DialogFooter>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={onClose}
                                >
                                    Cancelar
                                </Button>
                                <Button disabled={processing}>
                                    {rule ? 'Guardar' : 'Agregar regla'}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

export default function SellersIndex({
    sellers,
    rules,
    topics,
    fields,
    users,
}: Props) {
    const [seller, setSeller] = useState<Seller | null>(null);
    const [sellerOpen, setSellerOpen] = useState(false);
    const [rule, setRule] = useState<Rule | null>(null);
    const [ruleOpen, setRuleOpen] = useState(false);
    const label = (choices: Choice[], value: string) =>
        choices.find((c) => String(c.value) === value)?.label ?? value;
    const names = (ids: number[]) =>
        sellers
            .filter((s) => ids.includes(s.id))
            .map((s) => s.nombre)
            .join(', ') || 'Sin vendedores';

    const conditions = (r: Rule) =>
        [
            r.tema && `tema ${label(topics, r.tema)}`,
            r.pais && `teléfono que empieza con ${r.pais}`,
            r.campo && `${label(fields, r.campo)}: ${r.valores.join(' o ')}`,
        ]
            .filter(Boolean)
            .join(' · ') || 'Cualquier conversación';

    return (
        <>
            <Head title="Vendedores" />
            <div className="flex max-w-4xl flex-col gap-8 p-4">
                <section className="flex flex-col gap-4">
                    <div className="flex flex-wrap items-start justify-between gap-4">
                        <Heading
                            title="Vendedores"
                            description="Cuando el agente deriva una conversación, la asigna a un vendedor y le avisa. Quien ya tenía vendedor lo conserva."
                        />
                        <Button
                            onClick={() => {
                                setSeller(null);
                                setSellerOpen(true);
                            }}
                        >
                            <Plus /> Nuevo vendedor
                        </Button>
                    </div>
                    {sellers.length === 0 ? (
                        <EmptyState
                            icon={Contact}
                            title="Todavía no hay vendedores"
                            description="Hasta que cargues al menos uno, las derivaciones siguen llegando al email del negocio."
                        />
                    ) : (
                        <ul className="divide-y rounded-xl border">
                            {sellers.map((s) => (
                                <li
                                    key={s.id}
                                    className="flex items-center justify-between gap-3 p-3"
                                >
                                    <div className="min-w-0">
                                        <p className="font-medium">
                                            {s.nombre}{' '}
                                            {!s.activo && (
                                                <Badge variant="secondary">
                                                    No recibe
                                                </Badge>
                                            )}
                                        </p>
                                        <p className="truncate text-sm text-muted-foreground">
                                            {[
                                                s.email,
                                                s.whatsapp && `+${s.whatsapp}`,
                                                hoursText(s.horario),
                                            ]
                                                .filter(Boolean)
                                                .join(' · ')}
                                        </p>
                                    </div>
                                    <div className="flex shrink-0">
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            aria-label={`Editar a ${s.nombre}`}
                                            onClick={() => {
                                                setSeller(s);
                                                setSellerOpen(true);
                                            }}
                                        >
                                            <Pencil />
                                        </Button>
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            aria-label={`Borrar a ${s.nombre}`}
                                            onClick={() => {
                                                if (
                                                    confirm(
                                                        `¿Borrar a ${s.nombre}? Sus contactos se reparten de nuevo cuando vuelvan a escribir.`,
                                                    )
                                                ) {
                                                    router.delete(
                                                        SellerController.destroy.url(
                                                            s.id,
                                                        ),
                                                        {
                                                            preserveScroll: true,
                                                        },
                                                    );
                                                }
                                            }}
                                        >
                                            <Trash2 />
                                        </Button>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>

                {sellers.length > 0 && (
                    <section className="flex flex-col gap-4">
                        <div className="flex flex-wrap items-start justify-between gap-4">
                            <Heading
                                variant="small"
                                title="Reglas de reparto"
                                description="Se miran en orden. La primera que coincide y tiene un vendedor en horario se queda con la conversación. Sin reglas, o si ninguna coincide, se reparte por turno entre todos."
                            />
                            <Button
                                variant="outline"
                                onClick={() => {
                                    setRule(null);
                                    setRuleOpen(true);
                                }}
                            >
                                <Plus /> Nueva regla
                            </Button>
                        </div>
                        {rules.length > 0 && (
                            <ol className="divide-y rounded-xl border">
                                {rules.map((r) => (
                                    <li
                                        key={r.id}
                                        className="flex items-center justify-between gap-3 p-3"
                                    >
                                        <div className="min-w-0">
                                            <p className="font-medium">
                                                {r.orden}. {r.nombre}{' '}
                                                {!r.activo && (
                                                    <Badge variant="secondary">
                                                        Apagada
                                                    </Badge>
                                                )}
                                            </p>
                                            <p className="text-sm text-muted-foreground">
                                                {conditions(r)} →{' '}
                                                {names(r.vendedores)}
                                            </p>
                                        </div>
                                        <div className="flex shrink-0">
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                aria-label={`Editar la regla ${r.nombre}`}
                                                onClick={() => {
                                                    setRule(r);
                                                    setRuleOpen(true);
                                                }}
                                            >
                                                <Pencil />
                                            </Button>
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                aria-label={`Borrar la regla ${r.nombre}`}
                                                onClick={() => {
                                                    if (
                                                        confirm(
                                                            `¿Borrar la regla "${r.nombre}"?`,
                                                        )
                                                    ) {
                                                        router.delete(
                                                            SellerController.destroyRule.url(
                                                                r.id,
                                                            ),
                                                            {
                                                                preserveScroll: true,
                                                            },
                                                        );
                                                    }
                                                }}
                                            >
                                                <Trash2 />
                                            </Button>
                                        </div>
                                    </li>
                                ))}
                            </ol>
                        )}
                    </section>
                )}
            </div>

            <SellerDialog
                key={`s-${seller?.id ?? 'new'}-${sellerOpen}`}
                seller={seller}
                users={users}
                open={sellerOpen}
                onClose={() => setSellerOpen(false)}
            />
            <RuleDialog
                key={`r-${rule?.id ?? 'new'}-${ruleOpen}`}
                rule={rule}
                sellers={sellers}
                topics={topics}
                fields={fields}
                nextOrder={(rules.at(-1)?.orden ?? 0) + 1}
                open={ruleOpen}
                onClose={() => setRuleOpen(false)}
            />
        </>
    );
}
