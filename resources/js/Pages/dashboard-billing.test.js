import assert from 'node:assert/strict';
import test from 'node:test';
import {dashboardBilling} from './dashboard-billing.js';

test('the amount to pay excludes payments in review and uses the oldest payable deadline', () => {
    const bills = [
        {id: 1, status: 'pending', amount: 90000, due_date: '2026-10-01'},
        {id: 2, status: 'unpaid', amount: '30000', due_date: '2026-12-01'},
        {id: 3, status: 'overdue', amount: 50000, due_date: '2026-11-01'},
        {id: 4, status: 'paid', amount: 15000, due_date: '2026-09-01'},
    ];

    const summary = dashboardBilling(bills);

    assert.equal(summary.next.id, 3);
    assert.equal(summary.payableCount, 2);
    assert.equal(summary.payableTotal, 80000);
    assert.equal(summary.pendingCount, 1);
    assert.equal(summary.pendingTotal, 90000);
});

test('the latest monthly breakdown excludes cancelled bills and deposits, and keeps metered zero usage', () => {
    const rent = {type: 'rent', period_start: '2026-11-01', status: 'paid', amount: 700000};
    const water = {...rent, type: 'water', status: 'pending', water_usage_m3: 0, amount: 0};
    const summary = dashboardBilling([
        {...rent, status: 'cancelled', period_start: '2026-12-01'},
        {...rent, type: 'deposit', period_start: '2026-12-01'},
        {...rent, period_start: '2026-10-01'},
        rent, water,
    ]);

    assert.equal(summary.next, undefined);
    assert.equal(summary.breakdown.period, '2026-11-01');
    assert.deepEqual(summary.breakdown.current, [rent, water]);
    assert.equal(summary.breakdown.status, 'pending');
    assert.equal(summary.breakdown.hasUtilities, true);
});

test('empty and settled accounts have different messages and no payment action', () => {
    const empty = dashboardBilling([]);
    const settled = dashboardBilling([{type: 'deposit', status: 'paid', amount: 100000}]);

    assert.equal(empty.hasPaid, false);
    assert.equal(settled.hasPaid, true);
    assert.equal(empty.next, undefined);
    assert.equal(settled.next, undefined);
    assert.deepEqual(settled.breakdown.current, []);
    assert.equal(empty.breakdown.hasUtilities, false);
});
