import React, {useLayoutEffect, useRef, useState} from 'react';
import {Minus, TrendingDown, TrendingUp} from 'lucide-react';
import {money, periodLabel} from './payment-ui.jsx';

export function utilityBreakdown(invoice) {
    const waterAmount = Number(invoice?.water_amount || 0);
    const electricityAmount = Number(invoice?.electricity_amount || 0);
    const lateFeeAmount = Number(invoice?.late_fee_amount || 0);
    const explicitRent = invoice?.rent_amount;
    const rentAmount = explicitRent === null || explicitRent === undefined
        ? (['water', 'electricity'].includes(invoice?.type) ? 0 : Math.max(0, Number(invoice?.amount || 0) - waterAmount - electricityAmount - lateFeeAmount))
        : Number(explicitRent);

    return {
        rentAmount,
        waterAmount,
        waterUsage: invoice?.water_usage_m3 === null || invoice?.water_usage_m3 === undefined ? null : Number(invoice.water_usage_m3),
        electricityAmount,
        electricityUsage: invoice?.electricity_usage_kwh === null || invoice?.electricity_usage_kwh === undefined ? null : Number(invoice.electricity_usage_kwh),
        lateFeeAmount,
        total: Number(invoice?.amount || 0),
    };
}

export function utilityUsageLabel(value, unit) {
    return value === null ? 'Belum dicatat' : `${value.toLocaleString('id-ID')} ${unit}`;
}

function changePercent(current, previous) {
    if (!previous) {
        return null;
    }

    return Math.round(((current - previous) / previous) * 100);
}

function Trend({value}) {
    if (value === null || value === 0) {
        return <span className="utility-trend steady"><Minus size={14} aria-hidden="true"/> Stabil</span>;
    }

    const Icon = value > 0 ? TrendingUp : TrendingDown;

    return <span className={`utility-trend ${value > 0 ? 'up' : 'down'}`}><Icon size={14} aria-hidden="true"/> {Math.abs(value)}% {value > 0 ? 'naik' : 'turun'}</span>;
}

function smoothPath(points) {
    return points.reduce((path, point, index) => {
        if (index === 0) {
            return `M ${point.x} ${point.y}`;
        }

        const previous = points[index - 1];
        const controlX = (previous.x + point.x) / 2;

        return `${path} C ${controlX} ${previous.y}, ${controlX} ${point.y}, ${point.x} ${point.y}`;
    }, '');
}

export default function UtilityUsageChart({invoices}) {
    const groupedByPeriod = new Map();
    [...invoices]
        .filter(invoice => ['rent', 'water', 'electricity'].includes(invoice.type) && (
            invoice.water_usage_m3 !== null
            || invoice.electricity_usage_kwh !== null
            || Number(invoice.water_amount) > 0
            || Number(invoice.electricity_amount) > 0
        ))
        .sort((a, b) => a.period_start.localeCompare(b.period_start))
        .forEach(invoice => {
            const breakdown = utilityBreakdown(invoice);
            const existing = groupedByPeriod.get(invoice.period_start);
            if (!existing) {
                groupedByPeriod.set(invoice.period_start, {invoice, breakdown: {...breakdown}});
                return;
            }
            existing.breakdown.waterAmount += breakdown.waterAmount;
            existing.breakdown.electricityAmount += breakdown.electricityAmount;
            existing.breakdown.waterUsage = breakdown.waterUsage !== null
                ? Number(((existing.breakdown.waterUsage || 0) + breakdown.waterUsage).toFixed(2))
                : existing.breakdown.waterUsage;
            existing.breakdown.electricityUsage = breakdown.electricityUsage !== null
                ? Number(((existing.breakdown.electricityUsage || 0) + breakdown.electricityUsage).toFixed(2))
                : existing.breakdown.electricityUsage;
            if (invoice.status !== 'paid') {
                existing.invoice = invoice;
            }
        });
    const periods = Array.from(groupedByPeriod.values()).slice(-4);

    const stage = useRef(null);
    const [width, setWidth] = useState(760);
    const hasPeriods = periods.length > 0;

    useLayoutEffect(() => {
        if (!hasPeriods) return;
        const observer = new ResizeObserver(([entry]) => {
            setWidth(Math.max(245, Math.round(entry.contentRect.width)));
        });
        observer.observe(stage.current);
        return () => observer.disconnect();
    }, [hasPeriods]);

    if (!hasPeriods) {
        return <section className="utility-panel utility-empty">
            <div>
                <h2 id="utility-title">Biaya air dan listrik</h2>
                <p>Rincian m³ dan kWh akan muncul setelah pencatatan meter pertama.</p>
            </div>
        </section>;
    }

    const latest = periods.at(-1);
    const previous = periods.length > 1 ? periods.at(-2) : null;
    const latestUtilityTotal = latest.breakdown.waterAmount + latest.breakdown.electricityAmount;
    const previousUtilityTotal = previous
        ? previous.breakdown.waterAmount + previous.breakdown.electricityAmount
        : 0;
    const totalTrend = changePercent(latestUtilityTotal, previousUtilityTotal);
    const waterTrend = previous ? changePercent(latest.breakdown.waterAmount, previous.breakdown.waterAmount) : null;
    const electricityTrend = previous ? changePercent(latest.breakdown.electricityAmount, previous.breakdown.electricityAmount) : null;
    const highestCost = Math.max(1, ...periods.flatMap(({breakdown}) => [breakdown.waterAmount, breakdown.electricityAmount]));
    const chart = {
        width, height: width < 480 ? 205 : 270,
        top: 26, right: 20, bottom: 40,
        left: 12 + money(highestCost).length * 7,
    };
    const plotWidth = chart.width - chart.left - chart.right;
    const plotHeight = chart.height - chart.top - chart.bottom;
    const baseline = chart.top + plotHeight;
    const createPoints = (amountKey, xOffset) => periods.map(({breakdown}, index) => ({
        amount: breakdown[amountKey],
        x: chart.left + ((plotWidth / Math.max(1, periods.length - 1)) * index) + xOffset,
        y: chart.top + ((1 - (breakdown[amountKey] / highestCost)) * plotHeight),
    }));
    const waterPoints = createPoints('waterAmount', -4);
    const electricityPoints = createPoints('electricityAmount', 4);
    const waterPath = smoothPath(waterPoints);
    const electricityPath = smoothPath(electricityPoints);
    const waterArea = `${waterPath} L ${waterPoints.at(-1).x} ${baseline} L ${waterPoints[0].x} ${baseline} Z`;
    const electricityArea = `${electricityPath} L ${electricityPoints.at(-1).x} ${baseline} L ${electricityPoints[0].x} ${baseline} Z`;
    const gridValues = [highestCost, highestCost / 2, 0];

    return <section className="utility-panel" aria-labelledby="utility-title">
        <div className="utility-panel-heading">
            <div>
                <h2 id="utility-title">Biaya air dan listrik</h2>
                <p>{periods.length === 1 ? periodLabel(latest.invoice.period_start)
                    : periodLabel(periods[0].invoice.period_start) + ' – ' + periodLabel(latest.invoice.period_start)}</p>
            </div>
            <div className="utility-total-change">
                <span>Biaya utilitas {periodLabel(latest.invoice.period_start)}</span>
                <strong>{money(latestUtilityTotal)}</strong>
                {previous ? <Trend value={totalTrend}/> : <small>Butuh satu bulan lagi untuk melihat tren.</small>}
            </div>
        </div>

        <div className="utility-metric-grid">
            <article className="utility-metric water">
                <span className="utility-metric-icon" aria-hidden="true"><img src="/icons/3d/utility-water-3d.png" alt="" width="44" height="44"/></span>
                  <div><span>Tagihan air</span><strong>{money(latest.breakdown.waterAmount)}</strong><small>{utilityUsageLabel(latest.breakdown.waterUsage, 'm³')}</small></div>
                {previous && <Trend value={waterTrend}/>}
            </article>
            <article className="utility-metric electricity">
                <span className="utility-metric-icon" aria-hidden="true"><img src="/icons/3d/utility-electricity-3d.png" alt="" width="44" height="44"/></span>
                  <div><span>Tagihan listrik</span><strong>{money(latest.breakdown.electricityAmount)}</strong><small>{utilityUsageLabel(latest.breakdown.electricityUsage, 'kWh')}</small></div>
                {previous && <Trend value={electricityTrend}/>}
            </article>
        </div>

        <figure className="utility-chart">
            <figcaption className="utility-chart-heading">
                <strong>Biaya per bulan</strong>
                <div className="utility-legend" aria-label="Legenda grafik">
                    <span><i className="legend-water"/> Air</span>
                    <span><i className="legend-electricity"/> Listrik</span>
                </div>
            </figcaption>

            <div className="utility-line-stage" ref={stage}>
                <svg viewBox={`0 0 ${chart.width} ${chart.height}`} role="img" aria-labelledby="utility-chart-title utility-chart-description">
                    <title id="utility-chart-title">Grafik biaya air dan listrik per bulan</title>
                    <desc id="utility-chart-description">Dua garis membandingkan perubahan nominal biaya air dan listrik dari bulan ke bulan. Rincian lengkap tersedia setelah grafik.</desc>
                    <defs>
                        <linearGradient id="waterArea" x1="0" y1="0" x2="0" y2="1">
                            <stop offset="0%" stopColor="var(--utility-water)" stopOpacity="0.28"/>
                            <stop offset="100%" stopColor="var(--utility-water)" stopOpacity="0"/>
                        </linearGradient>
                        <linearGradient id="electricityArea" x1="0" y1="0" x2="0" y2="1">
                            <stop offset="0%" stopColor="var(--utility-electricity)" stopOpacity="0.24"/>
                            <stop offset="100%" stopColor="var(--utility-electricity)" stopOpacity="0"/>
                        </linearGradient>
                    </defs>

                    <g className="utility-grid-lines">
                        {gridValues.map((value, index) => {
                            const y = chart.top + ((plotHeight / 2) * index);

                            return <g key={value}>
                                <line x1={chart.left} y1={y} x2={chart.width - chart.right} y2={y}/>
                                <text x={chart.left - 12} y={y + 4} textAnchor="end">{value === 0 ? 'Rp0' : money(Math.round(value)).replace('Rp', 'Rp ')}</text>
                            </g>;
                        })}
                    </g>

                    <path className="utility-area utility-area-water" d={waterArea}/>
                    <path className="utility-area utility-area-electricity" d={electricityArea}/>
                    <path className="utility-line utility-line-water" d={waterPath}/>
                    <path className="utility-line utility-line-electricity" d={electricityPath}/>

                    {[
                        ['water', waterPoints],
                        ['electricity', electricityPoints],
                    ].map(([kind, points]) => <g className={`utility-points ${kind}`} key={kind}>
                        {points.map((point, index) => <g className={index === points.length - 1 ? 'is-current' : ''} key={`${kind}-${periods[index].invoice.id}`}>
                            {index === points.length - 1 && <circle className="utility-point-pulse" cx={point.x} cy={point.y} r="13"/>}
                            <circle className="utility-point-halo" cx={point.x} cy={point.y} r="8"/>
                            <circle className="utility-point" cx={point.x} cy={point.y} r="4.5"/>
                        </g>)}
                    </g>)}

                    {periods.map(({invoice}, index) => <text className="utility-axis-month" x={chart.left + ((plotWidth / Math.max(1, periods.length - 1)) * index)} y={chart.height - 12} textAnchor="middle" key={invoice.id}>
                        {periodLabel(invoice.period_start).split(' ')[0].slice(0, 3)}
                    </text>)}
                </svg>
            </div>

            <div className="utility-data-table" role="table" aria-label="Rincian pemakaian air dan listrik per bulan">
                {periods.map(({invoice, breakdown}, index) => {
                    const isCurrent = index === periods.length - 1;
                    const monthTotal = breakdown.waterAmount + breakdown.electricityAmount;
                    const [monthName, year] = periodLabel(invoice.period_start).split(' ');
                    const periodStatus = invoice.status === 'paid'
                        ? {text: 'Lunas', tone: 'paid'}
                        : isCurrent
                            ? {text: 'Saat ini', tone: 'current'}
                            : invoice.status === 'overdue'
                                ? {text: 'Terlambat', tone: 'overdue'}
                                : {text: 'Belum lunas', tone: 'unpaid'};

                    return <div className={`utility-data-row ${isCurrent ? 'is-current' : ''}`} role="row" key={invoice.id}>
                        <div className="utility-period-heading">
                            <div className="utility-period-label">
                                <small>{year}</small>
                                <strong role="rowheader">{monthName}</strong>
                            </div>
                            <span className={`utility-period-status is-${periodStatus.tone}`}><i aria-hidden="true"/>{periodStatus.text}</span>
                        </div>
                        <div className="utility-period-total">
                            <span>Total utilitas</span>
                            <strong>{money(monthTotal)}</strong>
                        </div>
                        <div className="utility-period-items">
                            <div className="utility-period-value water" role="cell">
                                <span><i aria-hidden="true"/>Air <em>· {utilityUsageLabel(breakdown.waterUsage, 'm³')}</em></span>
                                <strong>{money(breakdown.waterAmount)}</strong>
                            </div>
                            <div className="utility-period-value electricity" role="cell">
                                <span><i aria-hidden="true"/>Listrik <em>· {utilityUsageLabel(breakdown.electricityUsage, 'kWh')}</em></span>
                                <strong>{money(breakdown.electricityAmount)}</strong>
                            </div>
                        </div>
                    </div>;
                })}
            </div>
        </figure>
    </section>;
}
