export function dashboardBilling(invoices) {
    const payable = invoices.filter(invoice => ['unpaid', 'overdue'].includes(invoice.status))
        .sort((a, b) => a.due_date.localeCompare(b.due_date));
    const pending = invoices.filter(invoice => invoice.status === 'pending');
    const sum = bills => bills.reduce((value, invoice) => value + Number(invoice.amount), 0);

    const monthly = invoices.filter(invoice => ['rent', 'water', 'electricity'].includes(invoice.type) && invoice.status !== 'cancelled')
        .sort((a, b) => b.period_start.localeCompare(a.period_start));
    const period = monthly[0]?.period_start;
    const current = monthly.filter(invoice => invoice.period_start === period);
    const status = ['overdue', 'unpaid', 'pending', 'paid'].find(value => current.some(invoice => invoice.status === value));
    const hasUtilities = monthly.some(invoice => invoice.water_usage_m3 != null || invoice.electricity_usage_kwh != null
        || invoice.water_amount > 0 || invoice.electricity_amount > 0);

    return {
        next: payable[0],
        payableCount: payable.length,
        payableTotal: sum(payable),
        pendingCount: pending.length,
        pendingTotal: sum(pending),
        hasPaid: invoices.some(invoice => invoice.status === 'paid'),
        breakdown: {current, period, status, hasUtilities},
    };
}
