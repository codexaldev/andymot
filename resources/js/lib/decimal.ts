import Decimal from 'decimal.js';

/**
 * UI-only decimal preview helpers configured with ROUND_HALF_UP.
 * Authoritative financial calculations always execute on the backend via DecimalCalculator (R-FIN-01 / R-QUAL-01).
 */
const PreviewDecimal = Decimal.clone({
    precision: 20,
    rounding: Decimal.ROUND_HALF_UP,
});

export type DecimalInput = string | number;

function toDecimal(value: DecimalInput): Decimal {
    const normalized = typeof value === 'string' ? value.trim() : value;

    if (normalized === '' || normalized === null || normalized === undefined) {
        return new PreviewDecimal(0);
    }

    try {
        return new PreviewDecimal(normalized);
    } catch {
        return new PreviewDecimal(0);
    }
}

export function roundTotal(value: DecimalInput): string {
    return toDecimal(value)
        .toDecimalPlaces(2, Decimal.ROUND_HALF_UP)
        .toFixed(2);
}

export function roundUnit(value: DecimalInput): string {
    return toDecimal(value)
        .toDecimalPlaces(4, Decimal.ROUND_HALF_UP)
        .toFixed(4);
}

export function addTotals(left: DecimalInput, right: DecimalInput): string {
    return toDecimal(left)
        .plus(toDecimal(right))
        .toDecimalPlaces(2, Decimal.ROUND_HALF_UP)
        .toFixed(2);
}

export function subtractTotals(
    left: DecimalInput,
    right: DecimalInput,
): string {
    return toDecimal(left)
        .minus(toDecimal(right))
        .toDecimalPlaces(2, Decimal.ROUND_HALF_UP)
        .toFixed(2);
}

export function multiplyPreview(
    left: DecimalInput,
    right: DecimalInput,
    scale = 2,
): string {
    return toDecimal(left)
        .times(toDecimal(right))
        .toDecimalPlaces(scale, Decimal.ROUND_HALF_UP)
        .toFixed(scale);
}

export function previewTaxBreakdown(
    grossTotal: DecimalInput,
    taxRatePercent: DecimalInput,
): { base: string; tax: string; total: string } {
    const total = toDecimal(grossTotal).toDecimalPlaces(
        2,
        Decimal.ROUND_HALF_UP,
    );
    const rate = toDecimal(taxRatePercent);

    if (rate.lte(0)) {
        return {
            base: total.toFixed(2),
            tax: '0.00',
            total: total.toFixed(2),
        };
    }

    const divisor = new PreviewDecimal(1).plus(rate.div(100));
    const base = total.div(divisor).toDecimalPlaces(2, Decimal.ROUND_HALF_UP);
    const tax = total.minus(base).toDecimalPlaces(2, Decimal.ROUND_HALF_UP);

    return {
        base: base.toFixed(2),
        tax: tax.toFixed(2),
        total: total.toFixed(2),
    };
}

export function formatMoney(
    amount: DecimalInput,
    currencySymbol = 'S/',
): string {
    return `${currencySymbol} ${roundTotal(amount)}`;
}

export function formatQuantity(value: DecimalInput): string {
    const num = toDecimal(value);
    if (num.isInteger()) {
        return num.toFixed(0);
    }

    return num
        .toDecimalPlaces(4, Decimal.ROUND_HALF_UP)
        .toFixed(4)
        .replace(/0+$/, '')
        .replace(/\.$/, '');
}

export function calculateDiscountedLinePreview(
    quantity: DecimalInput,
    unitPrice: DecimalInput,
    discountPercent: DecimalInput,
): {
    gross: string;
    discountAmount: string;
    netTotal: string;
} {
    const qty = toDecimal(quantity);
    const price = toDecimal(unitPrice);
    const pct = toDecimal(discountPercent);

    const gross = qty.times(price).toDecimalPlaces(2, Decimal.ROUND_HALF_UP);
    const discountAmount = gross
        .times(pct)
        .div(100)
        .toDecimalPlaces(2, Decimal.ROUND_HALF_UP);
    const netTotal = gross
        .minus(discountAmount)
        .toDecimalPlaces(2, Decimal.ROUND_HALF_UP);

    return {
        gross: gross.toFixed(2),
        discountAmount: discountAmount.toFixed(2),
        netTotal: netTotal.toFixed(2),
    };
}
