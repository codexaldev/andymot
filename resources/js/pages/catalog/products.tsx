import { Link, router, useForm, usePage } from '@inertiajs/react';
import {
    FilterX,
    FolderTree,
    Package,
    Pencil,
    Plus,
    RotateCcw,
    Search,
    Tag,
} from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { InputError } from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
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
import { Switch } from '@/components/ui/switch';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { Textarea } from '@/components/ui/textarea';
import { AppLayout } from '@/layouts/app-layout';
import { formatMoney, roundTotal, subtractTotals } from '@/lib/decimal';
import {
    ACTIVE_STATUS_LABELS,
    BAJAJ_MODEL_SUGGESTIONS,
    PRODUCT_ORIGIN_LABELS,
    SUNAT_UNIT_LABELS,
    TAX_AFFECTATION_LABELS,
} from '@/lib/labels';
import {
    store as categoryStore,
    update as categoryUpdate,
} from '@/routes/product-categories';
import {
    index as productsIndex,
    store as productsStore,
    update as productsUpdate,
} from '@/routes/products';
import {
    destroy as productBranchPriceDestroy,
    upsert as productBranchPriceUpsert,
} from '@/routes/products/branch-price';
import type {
    PaginatedResponse,
    ProductCategoryItem,
    ProductItem,
    ProductOriginCode,
    SharedPageProps,
    SunatProductUnitCode,
    TaxAffectationCode,
} from '@/types';

type ProductsPageProps = {
    products: PaginatedResponse<ProductItem>;
    categories: ProductCategoryItem[];
    canManage: boolean;
    canManagePrices: boolean;
    canManageBranchPrices: boolean;
    canViewCosts: boolean;
    filters: {
        category_id: string;
        origin: string;
        tax_affectation: string;
        search: string;
    };
};

type ProductFormState = {
    product_category_id: string;
    sku: string;
    barcode: string;
    bajaj_oem_code: string;
    name: string;
    description: string;
    origin: ProductOriginCode;
    compatible_models: string[];
    sunat_unit_code: SunatProductUnitCode;
    is_fractional: boolean;
    tax_affectation: TaxAffectationCode;
    base_sale_price: string;
    preferential_sale_price: string;
    vip_sale_price: string;
    cost_price: string;
    minimum_stock: string;
    is_active: boolean;
};

const ORIGINS: ProductOriginCode[] = ['original', 'alternative'];
const PRODUCT_UNITS: SunatProductUnitCode[] = ['NIU', 'LTR', 'KGM', 'MTR'];
const TAX_AFFECTATIONS: TaxAffectationCode[] = [
    'taxed',
    'exempt',
    'unaffected',
];

export default function ProductsCatalog({
    products,
    categories,
    canManage,
    canManagePrices,
    canManageBranchPrices,
    canViewCosts,
    filters,
}: ProductsPageProps) {
    const { auth, company, branchContext } = usePage<SharedPageProps>().props;
    const [search, setSearch] = useState(filters.search);
    const [categoryFilter, setCategoryFilter] = useState(
        filters.category_id || 'all',
    );
    const [originFilter, setOriginFilter] = useState(filters.origin || 'all');
    const [taxFilter, setTaxFilter] = useState(
        filters.tax_affectation || 'all',
    );

    const [productDialogOpen, setProductDialogOpen] = useState(false);
    const [editingProduct, setEditingProduct] = useState<ProductItem | null>(
        null,
    );

    const [categoryDialogOpen, setCategoryDialogOpen] = useState(false);
    const [editingCategory, setEditingCategory] =
        useState<ProductCategoryItem | null>(null);

    const [branchPriceProduct, setBranchPriceProduct] =
        useState<ProductItem | null>(null);

    const productForm = useForm<ProductFormState>({
        product_category_id: '',
        sku: '',
        barcode: '',
        bajaj_oem_code: '',
        name: '',
        description: '',
        origin: 'original',
        compatible_models: ['Torito RE 4T'],
        sunat_unit_code: 'NIU',
        is_fractional: false,
        tax_affectation: 'taxed',
        base_sale_price: '0.00',
        preferential_sale_price: '0.00',
        vip_sale_price: '0.00',
        cost_price: '0.00',
        minimum_stock: '0',
        is_active: true,
    });

    const categoryForm = useForm({
        name: '',
        description: '',
        is_active: true,
    });

    const branchPriceForm = useForm({
        sale_price: '',
    });

    function handleFilter(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();
        router.get(
            productsIndex.url(),
            {
                search: search || undefined,
                category_id:
                    categoryFilter !== 'all' ? categoryFilter : undefined,
                origin: originFilter !== 'all' ? originFilter : undefined,
                tax_affectation: taxFilter !== 'all' ? taxFilter : undefined,
            },
            { preserveState: true, replace: true },
        );
    }

    function handleResetFilters(): void {
        setSearch('');
        setCategoryFilter('all');
        setOriginFilter('all');
        setTaxFilter('all');
        router.get(productsIndex.url(), {}, { replace: true });
    }

    function openCreateProduct(): void {
        setEditingProduct(null);
        productForm.setData({
            product_category_id: '',
            sku: '',
            barcode: '',
            bajaj_oem_code: '',
            name: '',
            description: '',
            origin: 'original',
            compatible_models: ['Torito RE 4T'],
            sunat_unit_code: 'NIU',
            is_fractional: false,
            tax_affectation: 'taxed',
            base_sale_price: '0.00',
            preferential_sale_price: '0.00',
            vip_sale_price: '0.00',
            cost_price: '0.00',
            minimum_stock: '0',
            is_active: true,
        });
        productForm.clearErrors();
        setProductDialogOpen(true);
    }

    function openEditProduct(product: ProductItem): void {
        setEditingProduct(product);
        productForm.setData({
            product_category_id:
                product.product_category_id !== null
                    ? String(product.product_category_id)
                    : '',
            sku: product.sku,
            barcode: product.barcode,
            bajaj_oem_code: product.bajaj_oem_code,
            name: product.name,
            description: product.description,
            origin: product.origin,
            compatible_models: product.compatible_models,
            sunat_unit_code: product.sunat_unit_code,
            is_fractional: product.is_fractional,
            tax_affectation: product.tax_affectation,
            base_sale_price: product.base_sale_price,
            preferential_sale_price: product.preferential_sale_price,
            vip_sale_price: product.vip_sale_price,
            cost_price: product.cost_price ?? '0.0000',
            minimum_stock: product.minimum_stock,
            is_active: product.is_active,
        });
        productForm.clearErrors();
        setProductDialogOpen(true);
    }

    function toggleCompatibleModel(model: string): void {
        const current = productForm.data.compatible_models;
        if (current.includes(model)) {
            productForm.setData(
                'compatible_models',
                current.filter((item) => item !== model),
            );

            return;
        }

        productForm.setData('compatible_models', [...current, model]);
    }

    function handleProductSubmit(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();

        productForm.transform((data) => ({
            ...data,
            product_category_id:
                data.product_category_id === ''
                    ? null
                    : Number(data.product_category_id),
        }));

        if (editingProduct) {
            productForm.put(productsUpdate.url(editingProduct.id), {
                preserveScroll: true,
                onSuccess: () => setProductDialogOpen(false),
            });

            return;
        }

        productForm.post(productsStore.url(), {
            preserveScroll: true,
            onSuccess: () => {
                productForm.reset();
                setProductDialogOpen(false);
            },
        });
    }

    function openCreateCategory(): void {
        setEditingCategory(null);
        categoryForm.setData({
            name: '',
            description: '',
            is_active: true,
        });
        categoryForm.clearErrors();
        setCategoryDialogOpen(true);
    }

    function openEditCategory(category: ProductCategoryItem): void {
        setEditingCategory(category);
        categoryForm.setData({
            name: category.name,
            description: category.description,
            is_active: category.is_active,
        });
        categoryForm.clearErrors();
        setCategoryDialogOpen(true);
    }

    function handleCategorySubmit(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();

        if (editingCategory) {
            categoryForm.put(categoryUpdate.url(editingCategory.id), {
                preserveScroll: true,
                onSuccess: () => setCategoryDialogOpen(false),
            });

            return;
        }

        categoryForm.post(categoryStore.url(), {
            preserveScroll: true,
            onSuccess: () => {
                categoryForm.reset();
                setCategoryDialogOpen(false);
            },
        });
    }

    function openBranchPrice(product: ProductItem): void {
        setBranchPriceProduct(product);
        branchPriceForm.setData(
            'sale_price',
            product.branch_override_price ?? product.base_sale_price,
        );
        branchPriceForm.clearErrors();
    }

    function handleBranchPriceSubmit(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();

        if (!branchPriceProduct) {
            return;
        }

        branchPriceForm.put(
            productBranchPriceUpsert.url(branchPriceProduct.id),
            {
                preserveScroll: true,
                onSuccess: () => setBranchPriceProduct(null),
            },
        );
    }

    function handleRemoveBranchPrice(): void {
        if (!branchPriceProduct) {
            return;
        }

        router.delete(productBranchPriceDestroy.url(branchPriceProduct.id), {
            preserveScroll: true,
            onSuccess: () => setBranchPriceProduct(null),
        });
    }

    const previewMarginDiff = subtractTotals(
        productForm.data.base_sale_price || '0',
        productForm.data.cost_price || '0',
    );

    return (
        <AppLayout
            title="Repuestos y categorías"
            subtitle="Catálogo compartido Bajaj con códigos SUNAT, afectación IGV y sobrescritura auditada de precios por sucursal"
        >
            <Tabs defaultValue="products">
                <TabsList
                    aria-label="Secciones del catálogo de repuestos"
                    className="flex-nowrap overflow-x-auto"
                >
                    <TabsTrigger
                        value="products"
                        className="border-b-2 border-transparent data-[state=active]:border-primary"
                    >
                        <Package className="size-4" />
                        Repuestos ({products.total})
                    </TabsTrigger>
                    <TabsTrigger
                        value="categories"
                        className="border-b-2 border-transparent data-[state=active]:border-primary"
                    >
                        <FolderTree className="size-4" />
                        Categorías ({categories.length})
                    </TabsTrigger>
                </TabsList>

                <TabsContent value="products">
                    <Card>
                        <CardHeader className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                            <div className="space-y-1">
                                <CardTitle className="flex flex-wrap items-center gap-2">
                                    <Package className="size-5 text-primary" />
                                    <span>
                                        Catálogo de repuestos ({products.total})
                                    </span>
                                    <Badge variant="outline">
                                        Compartido entre sucursales
                                    </Badge>
                                </CardTitle>
                                <CardDescription>
                                    {branchContext?.current_branch
                                        ? `Mostrando precios efectivos para ${branchContext.current_branch.code} — ${branchContext.current_branch.name}.`
                                        : 'En Vista Global se muestran los precios base del catálogo.'}
                                </CardDescription>
                            </div>
                            {auth.can.manage_products && (
                                <Button
                                    type="button"
                                    onClick={openCreateProduct}
                                    disabled={!canManage}
                                    title={
                                        !canManage
                                            ? 'Selecciona una sucursal activa para registrar repuestos.'
                                            : undefined
                                    }
                                >
                                    <Plus className="size-4" />
                                    Nuevo repuesto
                                </Button>
                            )}
                        </CardHeader>

                        <CardContent className="space-y-5">
                            <search>
                                <form
                                    onSubmit={handleFilter}
                                    className="grid gap-3 rounded-lg border bg-muted/30 p-4 sm:grid-cols-2 lg:grid-cols-5"
                                >
                                    <div className="space-y-1">
                                        <Label htmlFor="product_search">
                                            Buscar
                                        </Label>
                                        <Input
                                            id="product_search"
                                            type="search"
                                            placeholder="SKU, OEM Bajaj, barras o nombre..."
                                            value={search}
                                            onChange={(e) =>
                                                setSearch(e.target.value)
                                            }
                                        />
                                    </div>

                                    <div className="space-y-1">
                                        <Label htmlFor="product_category_filter">
                                            Categoría
                                        </Label>
                                        <Select
                                            value={categoryFilter}
                                            onValueChange={setCategoryFilter}
                                        >
                                            <SelectTrigger id="product_category_filter">
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                <SelectItem value="all">
                                                    Todas
                                                </SelectItem>
                                                {categories.map((category) => (
                                                    <SelectItem
                                                        key={category.id}
                                                        value={String(
                                                            category.id,
                                                        )}
                                                    >
                                                        {category.name}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                    </div>

                                    <div className="space-y-1">
                                        <Label htmlFor="product_origin_filter">
                                            Origen
                                        </Label>
                                        <Select
                                            value={originFilter}
                                            onValueChange={setOriginFilter}
                                        >
                                            <SelectTrigger id="product_origin_filter">
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                <SelectItem value="all">
                                                    Todos
                                                </SelectItem>
                                                {ORIGINS.map((origin) => (
                                                    <SelectItem
                                                        key={origin}
                                                        value={origin}
                                                    >
                                                        {
                                                            PRODUCT_ORIGIN_LABELS[
                                                                origin
                                                            ]
                                                        }
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                    </div>

                                    <div className="space-y-1">
                                        <Label htmlFor="product_tax_filter">
                                            Afectación IGV
                                        </Label>
                                        <Select
                                            value={taxFilter}
                                            onValueChange={setTaxFilter}
                                        >
                                            <SelectTrigger id="product_tax_filter">
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                <SelectItem value="all">
                                                    Todas
                                                </SelectItem>
                                                {TAX_AFFECTATIONS.map((tax) => (
                                                    <SelectItem
                                                        key={tax}
                                                        value={tax}
                                                    >
                                                        {
                                                            TAX_AFFECTATION_LABELS[
                                                                tax
                                                            ]
                                                        }
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                    </div>

                                    <div className="flex items-end gap-2">
                                        <Button type="submit" size="sm">
                                            <Search className="size-4" />
                                            Filtrar
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            onClick={handleResetFilters}
                                        >
                                            <FilterX className="size-4" />
                                            Limpiar
                                        </Button>
                                    </div>
                                </form>
                            </search>

                            <div
                                tabIndex={0}
                                role="region"
                                aria-labelledby="products-table-caption"
                                className="overflow-x-auto rounded-lg border"
                            >
                                <table className="w-full text-left text-sm">
                                    <caption
                                        id="products-table-caption"
                                        className="sr-only"
                                    >
                                        Catálogo de repuestos Bajaj y precios
                                        efectivos por sucursal
                                    </caption>
                                    <thead className="border-b bg-muted/50 text-xs text-muted-foreground uppercase">
                                        <tr>
                                            <th
                                                scope="col"
                                                className="px-4 py-3"
                                            >
                                                SKU / OEM
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-4 py-3"
                                            >
                                                Repuesto y compatibilidad
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-4 py-3"
                                            >
                                                Unidad
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-4 py-3 text-right"
                                            >
                                                Tarifas (Normal / Pref. / VIP)
                                            </th>
                                            {canViewCosts && (
                                                <th
                                                    scope="col"
                                                    className="px-4 py-3 text-right"
                                                >
                                                    Costo / Margen
                                                </th>
                                            )}
                                            <th
                                                scope="col"
                                                className="px-4 py-3"
                                            >
                                                Estado
                                            </th>
                                            {(canManage ||
                                                canManageBranchPrices) && (
                                                <th
                                                    scope="col"
                                                    className="px-4 py-3 text-right"
                                                >
                                                    Acciones
                                                </th>
                                            )}
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y">
                                        {products.data.length === 0 ? (
                                            <tr>
                                                <td
                                                    colSpan={
                                                        5 +
                                                        (canViewCosts ? 1 : 0) +
                                                        (canManage ||
                                                        canManageBranchPrices
                                                            ? 1
                                                            : 0)
                                                    }
                                                    className="px-4 py-8 text-center text-muted-foreground"
                                                >
                                                    No hay repuestos que
                                                    coincidan con los filtros
                                                    seleccionados.
                                                </td>
                                            </tr>
                                        ) : (
                                            products.data.map((product) => (
                                                <tr key={product.id}>
                                                    <td className="px-4 py-3 font-mono text-xs whitespace-nowrap">
                                                        <p className="font-semibold text-foreground">
                                                            {product.sku}
                                                        </p>
                                                        {product.bajaj_oem_code && (
                                                            <p className="text-muted-foreground">
                                                                OEM:{' '}
                                                                {
                                                                    product.bajaj_oem_code
                                                                }
                                                            </p>
                                                        )}
                                                        {product.barcode && (
                                                            <p className="text-[11px] text-muted-foreground">
                                                                EAN:{' '}
                                                                {
                                                                    product.barcode
                                                                }
                                                            </p>
                                                        )}
                                                    </td>
                                                    <td className="px-4 py-3">
                                                        <div className="flex flex-wrap items-center gap-1.5">
                                                            <span className="font-medium">
                                                                {product.name}
                                                            </span>
                                                            <Badge
                                                                variant={
                                                                    product.origin ===
                                                                    'original'
                                                                        ? 'default'
                                                                        : 'secondary'
                                                                }
                                                            >
                                                                {
                                                                    PRODUCT_ORIGIN_LABELS[
                                                                        product
                                                                            .origin
                                                                    ]
                                                                }
                                                            </Badge>
                                                        </div>
                                                        <p className="text-xs text-muted-foreground">
                                                            {product.category_name ??
                                                                'Sin categoría'}
                                                            {product
                                                                .compatible_models
                                                                .length > 0
                                                                ? ` · ${product.compatible_models.join(', ')}`
                                                                : ''}
                                                        </p>
                                                    </td>
                                                    <td className="px-4 py-3 text-xs whitespace-nowrap">
                                                        <div className="flex flex-wrap items-center gap-1">
                                                            <Badge
                                                                variant="outline"
                                                                className="font-mono"
                                                            >
                                                                {
                                                                    product.sunat_unit_code
                                                                }
                                                            </Badge>
                                                            {product.is_fractional && (
                                                                <Badge variant="secondary">
                                                                    Fracc.
                                                                </Badge>
                                                            )}
                                                        </div>
                                                        <p className="mt-1 text-muted-foreground">
                                                            {
                                                                TAX_AFFECTATION_LABELS[
                                                                    product
                                                                        .tax_affectation
                                                                ]
                                                            }
                                                        </p>
                                                    </td>
                                                    <td className="px-4 py-3 text-right font-mono text-xs whitespace-nowrap tabular-nums">
                                                        <p className="text-sm font-semibold text-foreground">
                                                            Normal:{' '}
                                                            {formatMoney(
                                                                product.base_sale_price,
                                                                company.currency_symbol,
                                                            )}
                                                        </p>
                                                        <p className="text-[11px] text-blue-700">
                                                            Pref.:{' '}
                                                            {formatMoney(
                                                                product.preferential_sale_price,
                                                                company.currency_symbol,
                                                            )}
                                                        </p>
                                                        <p className="text-[11px] text-emerald-700">
                                                            VIP:{' '}
                                                            {formatMoney(
                                                                product.vip_sale_price,
                                                                company.currency_symbol,
                                                            )}
                                                        </p>
                                                    </td>
                                                    {canViewCosts && (
                                                        <td className="px-4 py-3 text-right font-mono text-xs whitespace-nowrap tabular-nums">
                                                            <p>
                                                                Costo:{' '}
                                                                {formatMoney(
                                                                    product.cost_price ??
                                                                        '0',
                                                                    company.currency_symbol,
                                                                )}
                                                            </p>
                                                            <p className="text-muted-foreground">
                                                                Margen:{' '}
                                                                {formatMoney(
                                                                    product.margin_amount ??
                                                                        '0',
                                                                    company.currency_symbol,
                                                                )}
                                                                {product.margin_percent !==
                                                                    null &&
                                                                product.margin_percent !==
                                                                    undefined
                                                                    ? ` (${product.margin_percent}%)`
                                                                    : ''}
                                                            </p>
                                                        </td>
                                                    )}
                                                    <td className="px-4 py-3">
                                                        <Badge
                                                            variant={
                                                                product.is_active
                                                                    ? 'success'
                                                                    : 'secondary'
                                                            }
                                                        >
                                                            {product.is_active
                                                                ? ACTIVE_STATUS_LABELS.active
                                                                : ACTIVE_STATUS_LABELS.inactive}
                                                        </Badge>
                                                    </td>
                                                    {(canManage ||
                                                        canManageBranchPrices) && (
                                                        <td className="px-4 py-3 text-right">
                                                            <div className="flex justify-end gap-1.5">
                                                                {canManageBranchPrices && (
                                                                    <Button
                                                                        type="button"
                                                                        variant="outline"
                                                                        size="sm"
                                                                        onClick={() =>
                                                                            openBranchPrice(
                                                                                product,
                                                                            )
                                                                        }
                                                                    >
                                                                        <Tag className="size-3.5" />
                                                                        Precio
                                                                        sede
                                                                    </Button>
                                                                )}
                                                                {canManage && (
                                                                    <Button
                                                                        type="button"
                                                                        variant="ghost"
                                                                        size="sm"
                                                                        onClick={() =>
                                                                            openEditProduct(
                                                                                product,
                                                                            )
                                                                        }
                                                                    >
                                                                        <Pencil className="size-3.5" />
                                                                        Editar
                                                                    </Button>
                                                                )}
                                                            </div>
                                                        </td>
                                                    )}
                                                </tr>
                                            ))
                                        )}
                                    </tbody>
                                </table>
                            </div>

                            {products.last_page > 1 && (
                                <div className="flex flex-wrap items-center justify-between gap-2 text-xs text-muted-foreground">
                                    <span>
                                        Mostrando {products.from ?? 0}–
                                        {products.to ?? 0} de {products.total}{' '}
                                        repuestos
                                    </span>
                                    <div className="flex flex-wrap gap-1">
                                        {products.links.map((link, index) =>
                                            link.url ? (
                                                <Button
                                                    key={`${link.label}-${index}`}
                                                    size="sm"
                                                    variant={
                                                        link.active
                                                            ? 'default'
                                                            : 'outline'
                                                    }
                                                    asChild
                                                >
                                                    <Link href={link.url}>
                                                        {link.label
                                                            .replace(
                                                                '&laquo;',
                                                                '«',
                                                            )
                                                            .replace(
                                                                '&raquo;',
                                                                '»',
                                                            )}
                                                    </Link>
                                                </Button>
                                            ) : (
                                                <Button
                                                    key={`${link.label}-${index}`}
                                                    size="sm"
                                                    variant="ghost"
                                                    disabled
                                                >
                                                    {link.label
                                                        .replace('&laquo;', '«')
                                                        .replace(
                                                            '&raquo;',
                                                            '»',
                                                        )}
                                                </Button>
                                            ),
                                        )}
                                    </div>
                                </div>
                            )}
                        </CardContent>
                    </Card>
                </TabsContent>

                <TabsContent value="categories">
                    <Card>
                        <CardHeader className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                            <div className="space-y-1">
                                <CardTitle className="flex items-center gap-2">
                                    <FolderTree className="size-5 text-primary" />
                                    Categorías de repuestos ({categories.length}
                                    )
                                </CardTitle>
                                <CardDescription>
                                    Clasificación compartida para organizar el
                                    inventario y reportes de ventas.
                                </CardDescription>
                            </div>
                            {auth.can.manage_products && (
                                <Button
                                    type="button"
                                    onClick={openCreateCategory}
                                    disabled={!canManage}
                                >
                                    <Plus className="size-4" />
                                    Nueva categoría
                                </Button>
                            )}
                        </CardHeader>
                        <CardContent>
                            <div
                                tabIndex={0}
                                role="region"
                                aria-labelledby="categories-table-caption"
                                className="overflow-x-auto rounded-lg border"
                            >
                                <table className="w-full text-left text-sm">
                                    <caption
                                        id="categories-table-caption"
                                        className="sr-only"
                                    >
                                        Categorías compartidas de repuestos
                                    </caption>
                                    <thead className="border-b bg-muted/50 text-xs text-muted-foreground uppercase">
                                        <tr>
                                            <th
                                                scope="col"
                                                className="px-4 py-3"
                                            >
                                                Nombre
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-4 py-3"
                                            >
                                                Descripción
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-4 py-3 text-right"
                                            >
                                                Repuestos
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-4 py-3"
                                            >
                                                Estado
                                            </th>
                                            {canManage && (
                                                <th
                                                    scope="col"
                                                    className="px-4 py-3 text-right"
                                                >
                                                    Acciones
                                                </th>
                                            )}
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y">
                                        {categories.map((category) => (
                                            <tr key={category.id}>
                                                <td className="px-4 py-3 font-medium">
                                                    {category.name}
                                                </td>
                                                <td className="px-4 py-3 text-xs text-muted-foreground">
                                                    {category.description ||
                                                        '—'}
                                                </td>
                                                <td className="px-4 py-3 text-right font-mono text-xs tabular-nums">
                                                    {category.products_count}
                                                </td>
                                                <td className="px-4 py-3">
                                                    <Badge
                                                        variant={
                                                            category.is_active
                                                                ? 'success'
                                                                : 'secondary'
                                                        }
                                                    >
                                                        {category.is_active
                                                            ? ACTIVE_STATUS_LABELS.active
                                                            : ACTIVE_STATUS_LABELS.inactive}
                                                    </Badge>
                                                </td>
                                                {canManage && (
                                                    <td className="px-4 py-3 text-right">
                                                        <Button
                                                            type="button"
                                                            variant="outline"
                                                            size="sm"
                                                            onClick={() =>
                                                                openEditCategory(
                                                                    category,
                                                                )
                                                            }
                                                        >
                                                            <Pencil className="size-3.5" />
                                                            Editar
                                                        </Button>
                                                    </td>
                                                )}
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </CardContent>
                    </Card>
                </TabsContent>
            </Tabs>

            {/* Product Create / Edit Dialog */}
            <Dialog
                open={productDialogOpen}
                onOpenChange={setProductDialogOpen}
            >
                <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                    <DialogHeader>
                        <DialogTitle>
                            {editingProduct
                                ? 'Editar repuesto'
                                : 'Registrar repuesto'}
                        </DialogTitle>
                        <DialogDescription>
                            Especifica SKU, código OEM Bajaj, unidad SUNAT y
                            afectación IGV obligatoria.
                        </DialogDescription>
                    </DialogHeader>

                    <form
                        onSubmit={handleProductSubmit}
                        className="space-y-4"
                        noValidate
                    >
                        <div className="grid gap-4 sm:grid-cols-3">
                            <div className="space-y-1.5">
                                <Label htmlFor="prod_sku">
                                    SKU{' '}
                                    <span
                                        aria-hidden="true"
                                        className="text-destructive"
                                    >
                                        *
                                    </span>
                                </Label>
                                <Input
                                    id="prod_sku"
                                    name="sku"
                                    value={productForm.data.sku}
                                    onChange={(e) =>
                                        productForm.setData(
                                            'sku',
                                            e.target.value.toUpperCase(),
                                        )
                                    }
                                    placeholder="BAJ-EMB-TOR4T"
                                    required
                                    aria-invalid={Boolean(
                                        productForm.errors.sku,
                                    )}
                                />
                                <InputError message={productForm.errors.sku} />
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="prod_oem">
                                    Código OEM Bajaj
                                </Label>
                                <Input
                                    id="prod_oem"
                                    name="bajaj_oem_code"
                                    value={productForm.data.bajaj_oem_code}
                                    onChange={(e) =>
                                        productForm.setData(
                                            'bajaj_oem_code',
                                            e.target.value.toUpperCase(),
                                        )
                                    }
                                    placeholder="AA101437"
                                    aria-invalid={Boolean(
                                        productForm.errors.bajaj_oem_code,
                                    )}
                                />
                                <InputError
                                    message={productForm.errors.bajaj_oem_code}
                                />
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="prod_barcode">
                                    Código de barras
                                </Label>
                                <Input
                                    id="prod_barcode"
                                    name="barcode"
                                    value={productForm.data.barcode}
                                    onChange={(e) =>
                                        productForm.setData(
                                            'barcode',
                                            e.target.value.toUpperCase(),
                                        )
                                    }
                                    placeholder="7750100200501"
                                    aria-invalid={Boolean(
                                        productForm.errors.barcode,
                                    )}
                                />
                                <InputError
                                    message={productForm.errors.barcode}
                                />
                            </div>
                        </div>

                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="space-y-1.5">
                                <Label htmlFor="prod_name">
                                    Nombre del repuesto{' '}
                                    <span
                                        aria-hidden="true"
                                        className="text-destructive"
                                    >
                                        *
                                    </span>
                                </Label>
                                <Input
                                    id="prod_name"
                                    name="name"
                                    value={productForm.data.name}
                                    onChange={(e) =>
                                        productForm.setData(
                                            'name',
                                            e.target.value,
                                        )
                                    }
                                    placeholder="Kit de discos de embrague Torito 4T"
                                    required
                                    aria-invalid={Boolean(
                                        productForm.errors.name,
                                    )}
                                />
                                <InputError message={productForm.errors.name} />
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="prod_category">Categoría</Label>
                                <Select
                                    value={
                                        productForm.data.product_category_id ||
                                        'none'
                                    }
                                    onValueChange={(value) =>
                                        productForm.setData(
                                            'product_category_id',
                                            value === 'none' ? '' : value,
                                        )
                                    }
                                >
                                    <SelectTrigger id="prod_category">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="none">
                                            Sin categoría
                                        </SelectItem>
                                        {categories.map((category) => (
                                            <SelectItem
                                                key={category.id}
                                                value={String(category.id)}
                                            >
                                                {category.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError
                                    message={
                                        productForm.errors.product_category_id
                                    }
                                />
                            </div>
                        </div>

                        <div className="grid gap-4 sm:grid-cols-3">
                            <div className="space-y-1.5">
                                <Label htmlFor="prod_origin">
                                    Origen{' '}
                                    <span
                                        aria-hidden="true"
                                        className="text-destructive"
                                    >
                                        *
                                    </span>
                                </Label>
                                <Select
                                    value={productForm.data.origin}
                                    onValueChange={(value) =>
                                        productForm.setData(
                                            'origin',
                                            value as ProductOriginCode,
                                        )
                                    }
                                >
                                    <SelectTrigger id="prod_origin">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {ORIGINS.map((origin) => (
                                            <SelectItem
                                                key={origin}
                                                value={origin}
                                            >
                                                {PRODUCT_ORIGIN_LABELS[origin]}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError
                                    message={productForm.errors.origin}
                                />
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="prod_unit">
                                    Unidad SUNAT{' '}
                                    <span
                                        aria-hidden="true"
                                        className="text-destructive"
                                    >
                                        *
                                    </span>
                                </Label>
                                <Select
                                    value={productForm.data.sunat_unit_code}
                                    onValueChange={(value) =>
                                        productForm.setData(
                                            'sunat_unit_code',
                                            value as SunatProductUnitCode,
                                        )
                                    }
                                >
                                    <SelectTrigger id="prod_unit">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {PRODUCT_UNITS.map((unit) => (
                                            <SelectItem key={unit} value={unit}>
                                                {SUNAT_UNIT_LABELS[unit]}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError
                                    message={productForm.errors.sunat_unit_code}
                                />
                            </div>
                        </div>

                        <div className="space-y-2 rounded-lg border bg-muted/20 p-3">
                            <div className="flex items-center justify-between">
                                <p className="text-xs font-semibold text-foreground">
                                    Tarifas fijas del producto (totales finales
                                    directos)
                                </p>
                                {!canManagePrices && (
                                    <Badge variant="outline">
                                        Solo Administrador
                                    </Badge>
                                )}
                            </div>
                            <div className="grid gap-3 sm:grid-cols-3">
                                <div className="space-y-1.5">
                                    <Label htmlFor="prod_base_sale_price">
                                        Precio Normal ({company.currency_symbol}
                                        ){' '}
                                        <span
                                            aria-hidden="true"
                                            className="text-destructive"
                                        >
                                            *
                                        </span>
                                    </Label>
                                    <Input
                                        id="prod_base_sale_price"
                                        name="base_sale_price"
                                        type="text"
                                        inputMode="decimal"
                                        disabled={!canManagePrices}
                                        value={productForm.data.base_sale_price}
                                        onChange={(e) =>
                                            productForm.setData(
                                                'base_sale_price',
                                                e.target.value,
                                            )
                                        }
                                        required
                                        aria-invalid={Boolean(
                                            productForm.errors.base_sale_price,
                                        )}
                                    />
                                    <InputError
                                        message={
                                            productForm.errors.base_sale_price
                                        }
                                    />
                                </div>

                                <div className="space-y-1.5">
                                    <Label htmlFor="prod_preferential_sale_price">
                                        Precio Preferencial (
                                        {company.currency_symbol}){' '}
                                        <span
                                            aria-hidden="true"
                                            className="text-destructive"
                                        >
                                            *
                                        </span>
                                    </Label>
                                    <Input
                                        id="prod_preferential_sale_price"
                                        name="preferential_sale_price"
                                        type="text"
                                        inputMode="decimal"
                                        disabled={!canManagePrices}
                                        value={
                                            productForm.data
                                                .preferential_sale_price
                                        }
                                        onChange={(e) =>
                                            productForm.setData(
                                                'preferential_sale_price',
                                                e.target.value,
                                            )
                                        }
                                        required
                                        aria-invalid={Boolean(
                                            productForm.errors
                                                .preferential_sale_price,
                                        )}
                                    />
                                    <InputError
                                        message={
                                            productForm.errors
                                                .preferential_sale_price
                                        }
                                    />
                                </div>

                                <div className="space-y-1.5">
                                    <Label htmlFor="prod_vip_sale_price">
                                        Precio VIP ({company.currency_symbol}){' '}
                                        <span
                                            aria-hidden="true"
                                            className="text-destructive"
                                        >
                                            *
                                        </span>
                                    </Label>
                                    <Input
                                        id="prod_vip_sale_price"
                                        name="vip_sale_price"
                                        type="text"
                                        inputMode="decimal"
                                        disabled={!canManagePrices}
                                        value={productForm.data.vip_sale_price}
                                        onChange={(e) =>
                                            productForm.setData(
                                                'vip_sale_price',
                                                e.target.value,
                                            )
                                        }
                                        required
                                        aria-invalid={Boolean(
                                            productForm.errors.vip_sale_price,
                                        )}
                                    />
                                    <InputError
                                        message={
                                            productForm.errors.vip_sale_price
                                        }
                                    />
                                </div>
                            </div>
                        </div>

                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="space-y-1.5">
                                <Label htmlFor="prod_cost_price">
                                    Costo referencial ({company.currency_symbol}
                                    ){' '}
                                    <span
                                        aria-hidden="true"
                                        className="text-destructive"
                                    >
                                        *
                                    </span>
                                </Label>
                                <Input
                                    id="prod_cost_price"
                                    name="cost_price"
                                    type="text"
                                    inputMode="decimal"
                                    value={productForm.data.cost_price}
                                    onChange={(e) =>
                                        productForm.setData(
                                            'cost_price',
                                            e.target.value,
                                        )
                                    }
                                    required
                                    aria-invalid={Boolean(
                                        productForm.errors.cost_price,
                                    )}
                                />
                                <p className="text-xs text-muted-foreground">
                                    Margen base estimado:{' '}
                                    {company.currency_symbol}{' '}
                                    {roundTotal(previewMarginDiff)}
                                </p>
                                <InputError
                                    message={productForm.errors.cost_price}
                                />
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="prod_minimum_stock">
                                    Stock mínimo
                                </Label>
                                <Input
                                    id="prod_minimum_stock"
                                    name="minimum_stock"
                                    type="text"
                                    inputMode="decimal"
                                    value={productForm.data.minimum_stock}
                                    onChange={(e) =>
                                        productForm.setData(
                                            'minimum_stock',
                                            e.target.value,
                                        )
                                    }
                                    aria-invalid={Boolean(
                                        productForm.errors.minimum_stock,
                                    )}
                                />
                                <InputError
                                    message={productForm.errors.minimum_stock}
                                />
                            </div>
                        </div>

                        <div className="space-y-2">
                            <p className="text-sm font-medium">
                                Modelos Bajaj compatibles
                            </p>
                            <div className="flex flex-wrap gap-2">
                                {BAJAJ_MODEL_SUGGESTIONS.map((model) => {
                                    const selected =
                                        productForm.data.compatible_models.includes(
                                            model,
                                        );

                                    return (
                                        <Button
                                            key={model}
                                            type="button"
                                            size="sm"
                                            variant={
                                                selected ? 'default' : 'outline'
                                            }
                                            aria-pressed={selected}
                                            onClick={() =>
                                                toggleCompatibleModel(model)
                                            }
                                        >
                                            {model}
                                        </Button>
                                    );
                                })}
                            </div>
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="prod_description">
                                Descripción técnica
                            </Label>
                            <Textarea
                                id="prod_description"
                                name="description"
                                rows={2}
                                value={productForm.data.description}
                                onChange={(e) =>
                                    productForm.setData(
                                        'description',
                                        e.target.value,
                                    )
                                }
                            />
                        </div>

                        <div className="space-y-3 rounded-lg border p-3">
                            <div className="flex items-center justify-between gap-2">
                                <Label
                                    htmlFor="prod_is_fractional"
                                    className="font-normal"
                                >
                                    Permite venta fraccionable (ej. litros de
                                    aceite o metros de cable)
                                </Label>
                                <Switch
                                    id="prod_is_fractional"
                                    checked={productForm.data.is_fractional}
                                    onCheckedChange={(checked) =>
                                        productForm.setData(
                                            'is_fractional',
                                            checked,
                                        )
                                    }
                                />
                            </div>
                            <div className="flex items-center justify-between gap-2">
                                <Label htmlFor="prod_is_active">
                                    Repuesto activo
                                </Label>
                                <Switch
                                    id="prod_is_active"
                                    checked={productForm.data.is_active}
                                    onCheckedChange={(checked) =>
                                        productForm.setData(
                                            'is_active',
                                            checked,
                                        )
                                    }
                                />
                            </div>
                        </div>

                        <DialogFooter>
                            <DialogClose asChild>
                                <Button type="button" variant="outline">
                                    Cancelar
                                </Button>
                            </DialogClose>
                            <Button
                                type="submit"
                                disabled={productForm.processing}
                            >
                                {productForm.processing
                                    ? 'Guardando...'
                                    : 'Guardar repuesto'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* Category Create / Edit Dialog */}
            <Dialog
                open={categoryDialogOpen}
                onOpenChange={setCategoryDialogOpen}
            >
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>
                            {editingCategory
                                ? 'Editar categoría'
                                : 'Nueva categoría de repuestos'}
                        </DialogTitle>
                        <DialogDescription>
                            Organiza los repuestos Bajaj por sistema o familia.
                        </DialogDescription>
                    </DialogHeader>
                    <form
                        onSubmit={handleCategorySubmit}
                        className="space-y-4"
                        noValidate
                    >
                        <div className="space-y-1.5">
                            <Label htmlFor="cat_name">
                                Nombre{' '}
                                <span
                                    aria-hidden="true"
                                    className="text-destructive"
                                >
                                    *
                                </span>
                            </Label>
                            <Input
                                id="cat_name"
                                name="name"
                                value={categoryForm.data.name}
                                onChange={(e) =>
                                    categoryForm.setData('name', e.target.value)
                                }
                                required
                                aria-invalid={Boolean(categoryForm.errors.name)}
                            />
                            <InputError message={categoryForm.errors.name} />
                        </div>
                        <div className="space-y-1.5">
                            <Label htmlFor="cat_description">Descripción</Label>
                            <Textarea
                                id="cat_description"
                                name="description"
                                rows={2}
                                value={categoryForm.data.description}
                                onChange={(e) =>
                                    categoryForm.setData(
                                        'description',
                                        e.target.value,
                                    )
                                }
                            />
                        </div>
                        <div className="flex items-center justify-between gap-2 rounded-lg border p-3">
                            <Label htmlFor="cat_is_active">
                                Categoría activa
                            </Label>
                            <Switch
                                id="cat_is_active"
                                checked={categoryForm.data.is_active}
                                onCheckedChange={(checked) =>
                                    categoryForm.setData('is_active', checked)
                                }
                            />
                        </div>
                        <DialogFooter>
                            <DialogClose asChild>
                                <Button type="button" variant="outline">
                                    Cancelar
                                </Button>
                            </DialogClose>
                            <Button
                                type="submit"
                                disabled={categoryForm.processing}
                            >
                                {categoryForm.processing
                                    ? 'Guardando...'
                                    : 'Guardar categoría'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* Branch Price Override Dialog */}
            <Dialog
                open={branchPriceProduct !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setBranchPriceProduct(null);
                    }
                }}
            >
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>Precio por sucursal</DialogTitle>
                        <DialogDescription>
                            Sobrescritura auditada para{' '}
                            <strong className="text-foreground">
                                {branchPriceProduct?.name}
                            </strong>{' '}
                            en la sucursal activa (
                            {branchContext?.current_branch?.name}). Precio base
                            del catálogo:{' '}
                            {branchPriceProduct
                                ? formatMoney(
                                      branchPriceProduct.base_sale_price,
                                      company.currency_symbol,
                                  )
                                : ''}
                            .
                        </DialogDescription>
                    </DialogHeader>
                    <form
                        onSubmit={handleBranchPriceSubmit}
                        className="space-y-4"
                        noValidate
                    >
                        <div className="space-y-1.5">
                            <Label htmlFor="branch_override_sale_price">
                                Precio de venta en esta sucursal (
                                {company.currency_symbol}){' '}
                                <span
                                    aria-hidden="true"
                                    className="text-destructive"
                                >
                                    *
                                </span>
                            </Label>
                            <Input
                                id="branch_override_sale_price"
                                name="sale_price"
                                type="text"
                                inputMode="decimal"
                                value={branchPriceForm.data.sale_price}
                                onChange={(e) =>
                                    branchPriceForm.setData(
                                        'sale_price',
                                        e.target.value,
                                    )
                                }
                                required
                                aria-invalid={Boolean(
                                    branchPriceForm.errors.sale_price,
                                )}
                            />
                            <InputError
                                message={branchPriceForm.errors.sale_price}
                            />
                        </div>

                        <DialogFooter className="flex-col gap-2 sm:flex-row sm:justify-between">
                            {branchPriceProduct?.is_branch_price_overridden ? (
                                <Button
                                    type="button"
                                    variant="destructive"
                                    size="sm"
                                    onClick={handleRemoveBranchPrice}
                                >
                                    <RotateCcw className="size-3.5" />
                                    Volver al precio base
                                </Button>
                            ) : (
                                <span />
                            )}
                            <div className="flex gap-2">
                                <DialogClose asChild>
                                    <Button type="button" variant="outline">
                                        Cancelar
                                    </Button>
                                </DialogClose>
                                <Button
                                    type="submit"
                                    disabled={branchPriceForm.processing}
                                >
                                    {branchPriceForm.processing
                                        ? 'Guardando...'
                                        : 'Guardar precio'}
                                </Button>
                            </div>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
