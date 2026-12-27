/**
 * Real-time Analytics Loader
 * Fetches actual sales and order data from the database
 * NOW: Filters by COMPLETED orders only
 */

let analyticsData = null;
let analyticsCharts = {};
let selectedMonth = null;
let selectedYear = null;
let selectedBranch = 'all';
let resizeTimer = null; // Debounce resize events

// Initialize analytics on page load
document.addEventListener('DOMContentLoaded', function() {
    console.log('🚀 DOMContentLoaded - Initializing analytics...');
    
    // Wait a bit to ensure all DOM elements are fully loaded
    setTimeout(function() {
        const monthSelector = document.getElementById('month-selector');
        const branchSelector = document.getElementById('branch-selector');
        
        if (monthSelector) {
            console.log('✅ Month selector found');
            
            // Set default month to current month if not already set
            if (!monthSelector.value) {
                const today = new Date();
                const year = today.getFullYear();
                const month = String(today.getMonth() + 1).padStart(2, '0');
                const defaultValue = `${year}-${month}`;
                monthSelector.value = defaultValue;
                console.log(`📅 Set default month selector value to: ${defaultValue}`);
            } else {
                console.log(`📅 Month selector already has value: ${monthSelector.value}`);
            }
            
            // Add event listener to month selector
            monthSelector.addEventListener('change', function(e) {
                console.log(`🔄 Month changed to: ${this.value}`);
                console.log(`📅 Event details - Value: ${e.target.value}`);
                loadAnalytics();
            });
            
            // Also trigger on input event for better responsiveness
            monthSelector.addEventListener('input', function(e) {
                console.log(`🔄 Month input to: ${this.value}`);
                loadAnalytics();
            });
        } else {
            console.error('❌ Month selector element NOT FOUND!');
        }

        if (branchSelector) {
            if (!branchSelector.value) {
                branchSelector.value = 'all';
            }
            selectedBranch = branchSelector.value;
            branchSelector.addEventListener('change', function() {
                selectedBranch = this.value || 'all';
                console.log(`🏪 Branch changed to: ${selectedBranch}`);
                loadAnalytics();
            });
        }
        
        // Load analytics on page load
        loadAnalytics();
    }, 100);  // Small delay to ensure DOM is ready
});

// Handle window resize with debouncing to re-render charts responsively
window.addEventListener('resize', function() {
    clearTimeout(resizeTimer);
    resizeTimer = setTimeout(function() {
        console.log('📐 Window resized - Re-rendering charts...');
        if (analyticsData && analyticsData.success) {
            renderDashboardCharts();
        }
    }, 500); // Wait 500ms after resize stops before re-rendering
});

/** YYYY-MM-DD in the browser's local calendar (matches cashier "today" in localStorage). */
function adminLocalDateKey(d) {
    const y = d.getFullYear();
    const m = String(d.getMonth() + 1).padStart(2, '0');
    const day = String(d.getDate()).padStart(2, '0');
    return `${y}-${m}-${day}`;
}

function adminOrderLocalDateKey(order) {
    if (order.timestamp != null && order.timestamp !== '') {
        const n = Number(order.timestamp);
        if (!Number.isNaN(n)) {
            const ms = n > 0 && n < 1e12 ? n * 1000 : n;
            const d = new Date(ms);
            if (!Number.isNaN(d.getTime())) return adminLocalDateKey(d);
        }
    }
    if (order.date) {
        const d = new Date(order.date);
        if (!Number.isNaN(d.getTime())) return adminLocalDateKey(d);
    }
    return null;
}

function adminOrderIsActiveNonCancelled(order) {
    const st = String(order.status || order.order_status || '').trim().toLowerCase();
    return st !== 'cancelled' && st !== 'canceled';
}

function adminBranchBucket(order) {
    const b = String(order.branch || '')
        .toLowerCase()
        .replace(/\s+/g, ' ')
        .trim();
    if (b.includes('san jose del monte') || b.includes('sjdm')) return 'SM San Jose del Monte';
    if (b.includes('fairview')) return 'SM Fairview';
    return null;
}

function adminOrderMatchesBranch(order, branchFilter) {
    if (!branchFilter || branchFilter === 'all') return true;
    const bucket = adminBranchBucket(order);
    if (bucket) return bucket === branchFilter;
    return String(order.branch || '') === branchFilter;
}

/** Walk-in/manual orders saved only to localStorage when OrdersAPI.create fails have no DB id. */
function adminOrderIsUnsynced(order) {
    const id = order.order_db_id;
    if (id === null || id === undefined || id === '') return true;
    const n = Number(id);
    return Number.isNaN(n) || n <= 0;
}

function adminFilterJessieOrdersToday(branchFilter, unsyncedOnly) {
    let orders = [];
    try {
        orders = JSON.parse(localStorage.getItem('jessie_orders') || '[]');
    } catch (e) {
        return [];
    }
    if (!Array.isArray(orders) || orders.length === 0) return [];

    const todayKey = adminLocalDateKey(new Date());
    return orders.filter((o) => {
        const dk = adminOrderLocalDateKey(o);
        if (!dk || dk !== todayKey) return false;
        if (!adminOrderIsActiveNonCancelled(o)) return false;
        if (unsyncedOnly && !adminOrderIsUnsynced(o)) return false;
        return adminOrderMatchesBranch(o, branchFilter);
    });
}

function adminBuildTodayAggFromOrders(filtered) {
    const empty = {
        total_orders: 0,
        total_revenue: 0,
        avg_order_value: 0,
        today_channels: [],
        by_branch: {
            'SM Fairview': { orders: 0, revenue: 0 },
            'SM San Jose del Monte': { orders: 0, revenue: 0 }
        }
    };
    if (!filtered.length) return empty;

    const total_orders = filtered.length;
    const total_revenue = filtered.reduce((s, o) => s + Number(o.total || 0), 0);
    const avg_order_value = total_orders > 0 ? total_revenue / total_orders : 0;

    const countByType = new Map();
    const revenueByType = new Map();
    filtered.forEach((o) => {
        const t = o.orderType || o.order_type || 'Digital';
        countByType.set(t, (countByType.get(t) || 0) + 1);
        revenueByType.set(t, (revenueByType.get(t) || 0) + Number(o.total || 0));
    });
    const today_channels = Array.from(countByType.entries()).map(([type, count]) => ({
        type,
        count,
        revenue: revenueByType.get(type) || 0
    }));

    const branches = ['SM Fairview', 'SM San Jose del Monte'];
    const by_branch = { ...empty.by_branch };
    branches.forEach((b) => {
        const bos = filtered.filter((o) => adminBranchBucket(o) === b);
        by_branch[b] = {
            orders: bos.length,
            revenue: bos.reduce((s, o) => s + Number(o.total || 0), 0)
        };
    });

    return {
        total_orders,
        total_revenue,
        avg_order_value,
        today_channels,
        by_branch
    };
}

/**
 * Same-origin localStorage used by cashiers when API sync fails.
 * Used when MySQL returns zero "today" rows, or merged when some rows are unsynced only.
 */
function computeTodayFromLocalStorage(branchFilter) {
    return adminBuildTodayAggFromOrders(adminFilterJessieOrdersToday(branchFilter, false));
}

function computeUnsyncedTodayFromLocalStorage(branchFilter) {
    return adminBuildTodayAggFromOrders(adminFilterJessieOrdersToday(branchFilter, true));
}

function mergeTodayChannelRows(rowsA, rowsB) {
    const map = new Map();
    const typeKey = (t) => String(t || '').toLowerCase().replace(/[\s_-]+/g, '');
    [...(rowsA || []), ...(rowsB || [])].forEach((row) => {
        const k = typeKey(row.type);
        if (!k) return;
        const prev = map.get(k) || { type: row.type, count: 0, revenue: 0 };
        prev.type = row.type || prev.type;
        prev.count += Number(row.count || 0);
        prev.revenue += Number(row.revenue || 0);
        map.set(k, prev);
    });
    return Array.from(map.values());
}

function mergeTodayByBranchApiWithLocal(apiBranch, localBranch) {
    const keys = ['SM Fairview', 'SM San Jose del Monte'];
    const out = { ...(apiBranch || {}) };
    keys.forEach((k) => {
        const ao = Number(out[k]?.orders ?? out[k]?.order_count ?? 0);
        const lo = Number(localBranch[k]?.orders || 0);
        const ar = Number(out[k]?.revenue ?? out[k]?.total_revenue ?? 0);
        const lr = Number(localBranch[k]?.revenue || 0);
        out[k] = { orders: ao + lo, revenue: ar + lr };
    });
    return out;
}

/** PHP returns today_by_branch as list of { branch, order_count, total_revenue } */
function todayByBranchRowsToMap(rows) {
    const m = {
        'SM Fairview': { orders: 0, revenue: 0 },
        'SM San Jose del Monte': { orders: 0, revenue: 0 }
    };
    (rows || []).forEach((r) => {
        if (!r || typeof r !== 'object') return;
        const b = String(r.branch || '').trim();
        if (!b) return;
        m[b] = {
            orders: Number(r.order_count ?? r.orders ?? 0),
            revenue: Number(r.total_revenue ?? r.revenue ?? 0)
        };
    });
    return m;
}

function branchMapToTodayByBranchRows(map) {
    return ['SM Fairview', 'SM San Jose del Monte'].map((branch) => ({
        branch,
        order_count: Number(map[branch]?.orders || 0),
        total_revenue: Number(map[branch]?.revenue || 0)
    }));
}

function mergeTodayStatsObjects(db, add) {
    const o = Number(db.total_orders || 0);
    const r = Number(db.total_revenue || 0);
    const o2 = Number(add.total_orders || 0);
    const r2 = Number(add.total_revenue || 0);
    const total_orders = o + o2;
    const total_revenue = r + r2;
    return {
        total_orders,
        total_revenue,
        avg_order_value: total_orders > 0 ? total_revenue / total_orders : 0
    };
}

if (typeof window !== 'undefined') {
    window.__jc_computeTodayFromLocalStorage = computeTodayFromLocalStorage;
    window.__jc_computeUnsyncedTodayFromLocalStorage = computeUnsyncedTodayFromLocalStorage;
    window.__jc_mergeTodayByBranchApiWithLocal = mergeTodayByBranchApiWithLocal;
    window.__jc_applyTodayBranchCardsFromAnalytics = applyTodayBranchCardsFromAnalytics;
}

function supplementTodayKpisFromLocalStorageIfNeeded() {
    if (!analyticsData || !analyticsData.success) return;
    const db = analyticsData.today_stats || {};
    const dbOrders = Number(db.total_orders || 0);
    const dbRev = Number(db.total_revenue || 0);

    const branchKey = selectedBranch || 'all';
    const unsyncedBranch = computeUnsyncedTodayFromLocalStorage(branchKey);
    const unsyncedAll = computeUnsyncedTodayFromLocalStorage('all');
    const fullLocalBranch = computeTodayFromLocalStorage(branchKey);
    const fullLocalAll = computeTodayFromLocalStorage('all');

    const patchAll = analyticsData.today_stats_all != null;
    const dbAll = analyticsData.today_stats_all || {};
    const dbAllOrders = Number(dbAll.total_orders || 0);

    if (unsyncedBranch.total_orders > 0) {
        analyticsData.today_stats = mergeTodayStatsObjects(db, unsyncedBranch);
        analyticsData.today_channels = mergeTodayChannelRows(
            analyticsData.today_channels || [],
            unsyncedBranch.today_channels
        );
        const rowMap = todayByBranchRowsToMap(analyticsData.today_by_branch || []);
        const mergedMap = mergeTodayByBranchApiWithLocal(rowMap, unsyncedBranch.by_branch);
        analyticsData.today_by_branch = branchMapToTodayByBranchRows(mergedMap);
        if (patchAll) {
            analyticsData.today_stats_all = mergeTodayStatsObjects(dbAll, unsyncedAll);
            const rowMapAll = todayByBranchRowsToMap(analyticsData.today_by_branch_all || []);
            const mergedAll = mergeTodayByBranchApiWithLocal(rowMapAll, unsyncedAll.by_branch);
            analyticsData.today_by_branch_all = branchMapToTodayByBranchRows(mergedAll);
        }
        console.warn(
            'Admin today KPIs: merged unsynced localStorage order(s) (no order_db_id). Ensure OrdersAPI.create succeeds for multi-device reporting.'
        );
        return;
    }

    if (dbOrders === 0 && fullLocalBranch.total_orders > 0) {
        analyticsData.today_stats = {
            total_orders: fullLocalBranch.total_orders,
            total_revenue: fullLocalBranch.total_revenue,
            avg_order_value: fullLocalBranch.avg_order_value
        };
        analyticsData.today_channels = fullLocalBranch.today_channels;
        analyticsData.today_by_branch = branchMapToTodayByBranchRows(fullLocalBranch.by_branch);
        if (patchAll && dbAllOrders === 0 && fullLocalAll.total_orders > 0) {
            analyticsData.today_stats_all = {
                total_orders: fullLocalAll.total_orders,
                total_revenue: fullLocalAll.total_revenue,
                avg_order_value: fullLocalAll.avg_order_value
            };
            analyticsData.today_by_branch_all = branchMapToTodayByBranchRows(fullLocalAll.by_branch);
        }
        console.warn(
            'Admin today KPIs: no MySQL rows for today (filtered view); using jessie_orders from this browser.'
        );
    }
}

async function loadAnalytics() {
    try {
        console.log('📊 Fetching analytics from admin.php...');
        
        // Get month and year from selector or use current
        const monthSelector = document.getElementById('month-selector');
        let queryString = 'admin.php?analytics_api=1&action=dashboard';
        
        if (monthSelector && monthSelector.value) {
            const [year, month] = monthSelector.value.split('-');
            queryString += `&year=${year}&month=${month}`;
            selectedYear = year;
            selectedMonth = month;
            console.log(`✅ Month Selector Value: ${monthSelector.value}, Query: ${queryString}`);
        } else {
            console.warn('⚠️ Month selector has no value');
        }

        const branchSelector = document.getElementById('branch-selector');
        const activeBranch = branchSelector ? (branchSelector.value || 'all') : (selectedBranch || 'all');
        selectedBranch = activeBranch;
        queryString += `&branch=${encodeURIComponent(activeBranch)}`;
        
        console.log(`🔗 Full URL: ${window.location.origin}/${queryString.replace('admin.php', 'public/admin/admin.php')}`);
        
        const response = await fetch(queryString, { credentials: 'same-origin' });
        
        // Log response status
        console.log(`🔄 Response Status: ${response.status} ${response.statusText}`);
        
        if (!response.ok) {
            // Try to get error details
            const errorText = await response.text();
            console.error(`❌ HTTP Error: ${response.status}`);
            console.error(`📝 Response Body: ${errorText}`);
            throw new Error(`HTTP Error: ${response.status} - ${errorText.substring(0, 200)}`);
        }
        
        const jsonText = await response.text();
        console.log(`📦 Response length: ${jsonText.length} bytes`);
        
        analyticsData = JSON.parse(jsonText);
        if (analyticsData.success) {
            supplementTodayKpisFromLocalStorageIfNeeded();
            console.log('✅ Analytics data received (COMPLETED ORDERS ONLY):', analyticsData);
            console.log(`📅 API returned month: ${analyticsData.month}, year: ${analyticsData.year}`);
            updateDashboardWithAnalytics();
            renderDashboardCharts();
            applyTodayBranchCardsFromAnalytics();
            try {
                document.dispatchEvent(new CustomEvent('jc-admin-analytics-ready'));
            } catch (e) {
                /* ignore */
            }
        } else {
            console.error('❌ Analytics API error:', analyticsData.message);
            showAnalyticsError(analyticsData.message);
        }
    } catch (error) {
        console.error('❌ Error loading analytics:', error);
        console.error('📋 Error details:', error.message);
        showAnalyticsError('Failed to load analytics. Check console for details: ' + error.message);
    }
}

/**
 * Orange / blue / purple "today" cards: use dashboard payload only (avoids action=today 500s).
 * Prefers today_by_branch_all + today_stats_all when the API sends them (consolidated across branches).
 */
function applyTodayBranchCardsFromAnalytics() {
    if (!analyticsData || !analyticsData.success) return;

    const tbRows = analyticsData.today_by_branch_all || analyticsData.today_by_branch || [];
    const byBranch = todayByBranchRowsToMap(tbRows);
    const ts = analyticsData.today_stats_all || analyticsData.today_stats || {};
    const totalOrders = Number(ts.total_orders || 0);

    const fairviewOrders = byBranch['SM Fairview']?.orders || 0;
    const sjdmOrders = byBranch['SM San Jose del Monte']?.orders || 0;

    const smSjdmCount = document.getElementById('sm-sjdm-count');
    const smFairviewCount = document.getElementById('sm-fairview-count');
    const totalOrdersCount = document.getElementById('total-orders-count');

    if (smSjdmCount) {
        smSjdmCount.textContent = sjdmOrders;
        smSjdmCount.style.color = '#fff';
    }
    if (smFairviewCount) {
        smFairviewCount.textContent = fairviewOrders;
        smFairviewCount.style.color = '#fff';
    }
    if (totalOrdersCount) {
        totalOrdersCount.textContent = totalOrders;
        totalOrdersCount.style.color = '#fff';
    }

    console.log(`✅ Today's branch cards (from dashboard): Fairview=${fairviewOrders}, SJDM=${sjdmOrders}, Total=${totalOrders}`);
}

function showAnalyticsError(message) {
    // Optionally show error toast or notification
    const errorMsg = `Analytics Error: ${message}`;
    console.warn(errorMsg);
}

function updateDashboardWithAnalytics() {
    if (!analyticsData || !analyticsData.success) {
        console.error('❌ Cannot update dashboard: invalid analytics data', analyticsData);
        return;
    }
    
    const stats = analyticsData.month_stats || {};
    const topProducts = analyticsData.top_products || [];
    const today = analyticsData.today_stats || {};
    const growthPercent = analyticsData.growth_percent ?? 0;
    const month = analyticsData.month;  // Get from API response
    const year = analyticsData.year;    // Get from API response
    
    console.log('🚀 updateDashboardWithAnalytics called');
    console.log(`📅 API returned - Month: ${month}, Year: ${year}`);
    console.log('📊 Stats (COMPLETED ORDERS):', stats);
    console.log('📊 Top Products:', topProducts);
    
    // Update hero section - Current Month Revenue
    const heroLabel = document.querySelector('.cd-hero-label');
    const heroAmount = document.querySelector('.cd-hero-amount');
    
    console.log(`✅ Found hero label: ${!!heroLabel}`);
    console.log(`✅ Found hero amount: ${!!heroAmount}`);
    
    // Calculate month name
    let monthName = 'Unknown Month';
    try {
        if (month && year) {
            const dateObj = new Date(year, month - 1);
            monthName = dateObj.toLocaleString('default', { month: 'long', year: 'numeric' });
            console.log(`📅 Calculated month name: ${monthName} from month=${month}, year=${year}`);
        }
    } catch (e) {
        console.error('❌ Error calculating month name:', e);
    }
    
    if (heroLabel) {
        const newText = `Current Month Revenue — ${monthName}`;
        heroLabel.textContent = newText;
        console.log(`✅ Updated hero label to: ${newText}`);
    } else {
        console.error('❌ Hero label element not found!');
    }
    
    if (heroAmount) {
        const revenue = stats.total_revenue || 0;
        heroAmount.textContent = `₱${Number(revenue).toLocaleString('en-PH', {minimumFractionDigits: 2, maximumFractionDigits: 2})}`;
        heroAmount.style.color = revenue > 0 ? '#000' : '#999';
        console.log(`✅ Updated hero amount to: ₱${revenue}`);
    }
    
    // Update chart month label
    const chartMonthLabel = document.getElementById('chart-month-label');
    if (chartMonthLabel) {
        chartMonthLabel.textContent = monthName;
    }
    
    // Update KPI Pills
    const pills = document.querySelectorAll('.cd-pill');
    if (pills.length >= 3) {
        // Total Orders pill
        const ordersPillVal = pills[0].querySelector('.cd-pill-val');
        if (ordersPillVal) {
            ordersPillVal.textContent = (stats.total_orders || 0).toLocaleString();
        }
        
        // Avg Order Value pill
        const avgPillVal = pills[1].querySelector('.cd-pill-val');
        if (avgPillVal) {
            avgPillVal.textContent = `₱${Number(stats.avg_order_value || 0).toFixed(2)}`;
        }
        
        // Top Drink pill - now displays the actual top drink name
        const topDrinkPillVal = pills[2].querySelector('.cd-pill-val');
        if (topDrinkPillVal) {
            if (topProducts.length > 0) {
                topDrinkPillVal.textContent = topProducts[0].name || 'N/A';
                topDrinkPillVal.style.fontSize = 'inherit';
            } else {
                topDrinkPillVal.textContent = 'No Data';
                topDrinkPillVal.style.fontSize = 'inherit';
            }
        }
    }
    
    // Update growth percentage badge - REMOVED (badge no longer displayed)
    // const growthBadge = document.querySelector('.cd-badge-up');
    // if (growthBadge) {
    //     const icon = growthPercent >= 0 ? 'fa-arrow-trend-up' : 'fa-arrow-trend-down';
    //     const sign = growthPercent >= 0 ? '+' : '';
    //     growthBadge.innerHTML = `<i class="fa-solid ${icon}"></i> ${sign}${growthPercent.toFixed(1)}% vs last month`;
    //     growthBadge.style.color = growthPercent >= 0 ? '#059669' : '#dc2626';
    // }
    
    // Update KPI Cards (4 cards: Revenue, Drinks, Top Drink, Online Share)
    const kpiCards = document.querySelectorAll('.cd-kpi-card');
    if (kpiCards.length >= 3) {
        // Total Revenue
        const revenueValue = kpiCards[0].querySelector('.cd-kpi-value');
        if (revenueValue) {
            const revenue = stats.total_revenue || 0;
            revenueValue.textContent = `₱${Number(revenue).toLocaleString('en-PH', {minimumFractionDigits: 0, maximumFractionDigits: 0})}`;
        }
        
        // Total Drinks Sold
        const drinksValue = kpiCards[1].querySelector('.cd-kpi-value');
        if (drinksValue) {
            const totalDrinks = analyticsData.total_drinks || 0;
            drinksValue.textContent = totalDrinks.toLocaleString();
        }
        
        // Top Selling Drink
        if (topProducts.length > 0) {
            const topDrinkValue = kpiCards[2].querySelector('.cd-kpi-value');
            const topDrinkSub = kpiCards[2].querySelector('.cd-kpi-sub');
            if (topDrinkValue) {
                topDrinkValue.textContent = topProducts[0].name;
                topDrinkValue.style.fontSize = '22px';
            }
            if (topDrinkSub) {
                const qty = topProducts[0].quantity || 0;
                const revenue = topProducts[0].revenue || 0;
                topDrinkSub.textContent = `${qty.toLocaleString()} orders this month · ₱${Number(revenue).toLocaleString('en-PH', {minimumFractionDigits: 0, maximumFractionDigits: 0})}`;
            }
        } else {
            const topDrinkValue = kpiCards[2].querySelector('.cd-kpi-value');
            const topDrinkSub = kpiCards[2].querySelector('.cd-kpi-sub');
            if (topDrinkValue) topDrinkValue.textContent = 'No Data';
            if (topDrinkSub) topDrinkSub.textContent = 'No completed-order drink data this month';
        }

        // Online Orders Share (4th card) — prefer today's channel mix when present
        if (kpiCards.length >= 4) {
            const channels = analyticsData.today_channels || analyticsData.channels || [];
            const typeNorm = (t) => String(t || '').toLowerCase().replace(/[\s_-]+/g, '');
            const onlineCount = channels
                .filter(ch => {
                    const t = typeNorm(ch.type);
                    return t === 'digital' || t === 'takeout';
                })
                .reduce((sum, ch) => sum + Number(ch.count || 0), 0);
            const totalCount = channels.reduce((sum, ch) => sum + Number(ch.count || 0), 0);
            const onlineShare = totalCount > 0 ? ((onlineCount / totalCount) * 100) : 0;
            const onlineShareValue = kpiCards[3].querySelector('.cd-kpi-value');
            const onlineShareSub = kpiCards[3].querySelector('.cd-kpi-sub');

            if (onlineShareValue) {
                onlineShareValue.textContent = `${onlineShare.toFixed(1)}%`;
                onlineShareValue.style.fontSize = '28px';
            }
            if (onlineShareSub) {
                onlineShareSub.textContent = totalCount > 0
                    ? `${onlineCount.toLocaleString()} online orders out of ${totalCount.toLocaleString()} total`
                    : 'No completed online orders this month';
            }
        }
    }
    
    // Update Sparkline Cards
    const sparkCards = document.querySelectorAll('.cd-spark-card');
    if (sparkCards.length >= 4) {
        // Today Revenue
        const revenueSparkVal = sparkCards[0].querySelector('.cd-spark-value');
        if (revenueSparkVal) {
            revenueSparkVal.textContent = `₱${Number(today.total_revenue || 0).toLocaleString('en-PH', {minimumFractionDigits: 0, maximumFractionDigits: 0})}`;
        }
        
        // Today Orders
        const ordersSparkVal = sparkCards[1].querySelector('.cd-spark-value');
        if (ordersSparkVal) {
            ordersSparkVal.textContent = (today.total_orders || 0).toLocaleString();
        }
        
        // Today Avg Order Value
        const avgSparkVal = sparkCards[2].querySelector('.cd-spark-value');
        if (avgSparkVal) {
            avgSparkVal.textContent = `₱${Number(today.avg_order_value || 0).toFixed(2)}`;
        }

        // Walk-in Share — use today's channel mix (not month aggregate)
        const walkinSparkVal = sparkCards[3].querySelector('.cd-spark-value');
        if (walkinSparkVal) {
            const chToday = analyticsData.today_channels || analyticsData.channels || [];
            const typeNorm = (t) => String(t || '').toLowerCase().replace(/[\s_-]+/g, '');
            const walkinCount = chToday
                .filter(ch => typeNorm(ch.type) === 'walkin')
                .reduce((sum, ch) => sum + Number(ch.count || 0), 0);
            const totalCount = chToday.reduce((sum, ch) => sum + Number(ch.count || 0), 0);
            const walkinShare = totalCount > 0 ? (walkinCount / totalCount) * 100 : 0;
            walkinSparkVal.textContent = `${walkinShare.toFixed(1)}%`;
        }
    }
    
    // Update Top Products Table - REMOVED (section no longer displayed)
    // updateTopProductsTable(topProducts);
    
    console.log('✅ Dashboard analytics updated with REAL DATA (COMPLETED ORDERS)');
}

function updateTopProductsTable(topProducts) {
    const tableBody = document.querySelector('.cd-products-table tbody');
    if (!tableBody) {
        console.warn('Top products table not found');
        return;
    }
    
    if (!topProducts || topProducts.length === 0) {
        tableBody.innerHTML = '<tr><td colspan="6" style="text-align:center;padding:24px;color:#999;">No sales data available for completed orders</td></tr>';
        console.warn('⚠️ No product data - showing empty state');
        return;
    }
    
    // Calculate total revenue for percentage calculations
    const totalRevenue = topProducts.reduce((sum, p) => sum + Number(p.revenue || 0), 0);
    
    tableBody.innerHTML = topProducts.map((product, index) => {
        const rank = index + 1;
        const revenue = Number(product.revenue || 0);
        const quantity = Number(product.quantity || 0);
        const sharePercent = totalRevenue > 0 ? (revenue / totalRevenue) * 100 : 0;
        const colors = ['#2E7D32', '#6B4E9E', '#F57C00', '#0288D1', '#00897B', '#e53935', '#8D6E63', '#558B2F'];
        const color = colors[index % colors.length];
        
        return `
            <tr>
                <td>${rank}</td>
                <td><span class="cd-dot" style="background:${color};"></span>${product.name || 'N/A'}</td>
                <td>₱${quantity > 0 ? Number(revenue / quantity).toFixed(0) : 0}</td>
                <td>${quantity.toLocaleString()}</td>
                <td>₱${Number(revenue).toLocaleString('en-PH', {minimumFractionDigits: 0, maximumFractionDigits: 0})}</td>
                <td><div class="cd-bar-fill" style="--pct:${sharePercent}%;--clr:${color};"></div></td>
            </tr>
        `;
    }).join('');
    
    console.log('✅ Top products table updated:', topProducts.length, 'items (COMPLETED ORDERS)');
}

function renderDashboardCharts() {
    if (!analyticsData) return;
    
    const dailyTrend = analyticsData.daily_trend || [];
    const channels = analyticsData.channels || [];
    const branchChannels = analyticsData.branch_channels || [];
    
    // Daily Revenue Line Chart
    renderRevenueLineChart(dailyTrend);
    
    // Order Source Donut Charts (only Online Orders and Walk-in, NOT Delivery or Social/Promo)
    renderConsolidatedChannelChart(channels);
    renderBranchChannelChart(branchChannels, 'SM Fairview', 'db-donut-chart-fairview', 'legend-fairview');
    renderBranchChannelChart(branchChannels, 'SM San Jose del Monte', 'db-donut-chart-sjdm', 'legend-sjdm');

    // Top-selling items horizontal ranking chart
    renderTopItemsHorizontalChart(analyticsData.top_products || []);
}

function renderRevenueLineChart(dailyData) {
    const ctx = document.getElementById('db-revenue-line-chart');
    if (!ctx) {
        console.error('❌ Canvas element db-revenue-line-chart not found!');
        return;
    }
    
    console.log('✅ Found revenue line chart canvas');
    
    // Handle empty data - create empty chart
    let dates = [];
    let revenues = [];
    
    const hasRevenueData = Array.isArray(dailyData) && dailyData.length > 0;
    if (hasRevenueData) {
        dates = dailyData.map(d => {
            const date = new Date(d.date);
            return (date.getMonth() + 1) + '/' + date.getDate();
        });
        revenues = dailyData.map(d => Number(d.revenue) || 0);
        console.log(`✅ Daily trend data: ${dates.length} days`);
    } else {
        // Even with no data, show empty chart
        dates = ['No Data'];
        revenues = [0];
        console.warn('⚠️ No daily revenue data available');
    }

    const revenueNoDataNote = document.getElementById('no-data-revenue-note');
    if (revenueNoDataNote) {
        revenueNoDataNote.style.display = hasRevenueData ? 'none' : 'block';
    }
    
    // Destroy previous chart if exists
    if (analyticsCharts.revenueChart) {
        analyticsCharts.revenueChart.destroy();
        console.log('🔄 Destroyed previous revenue chart');
    }
    
    // Use parent container size and let Chart.js handle responsive resizing.
    const container = ctx.parentElement;
    let gradientHeight = 400;
    if (container) {
        const rect = container.getBoundingClientRect();
        if (rect.height > 0) {
            gradientHeight = Math.max(300, Math.floor(rect.height));
        }
    }

    const ctx2d = ctx.getContext('2d');
    
    // Calculate max revenue for dynamic Y-axis scaling
    const maxRevenue = Math.max(...revenues, 0);
    
    // Define standard tick levels - auto-generated based on max revenue
    let maxTickValue = 5000; // Default max
    let tickInterval = 1000; // Changed to 1000 interval
    
    if (maxRevenue > 5000) {
        maxTickValue = Math.ceil(maxRevenue / 1000) * 1000; // Round up to nearest 1000
        tickInterval = 1000;
    }
    
    // Create tick labels function - properly formats all values
    const createTickLabel = function(value) {
        if (value === 0) {
            return '₱0';
        }
        return '₱' + Math.floor(value).toLocaleString('en-PH');
    };
    
    // Create gradient fill for the area under the line with improved colors
    const gradient = ctx2d.createLinearGradient(0, 0, 0, gradientHeight);
    gradient.addColorStop(0, 'rgba(46, 125, 50, 0.3)');
    gradient.addColorStop(0.5, 'rgba(46, 125, 50, 0.15)');
    gradient.addColorStop(1, 'rgba(46, 125, 50, 0.02)');
    
    try {
        analyticsCharts.revenueChart = new Chart(ctx, {
        type: 'line',
        data: {
            labels: dates,
            datasets: [{
                label: 'Revenue (₱)',
                data: revenues,
                borderColor: '#2E7D32',
                backgroundColor: gradient,
                borderWidth: 4,
                fill: true,
                tension: 0.6,
                pointRadius: 8,
                pointHoverRadius: 14,
                pointBackgroundColor: '#2E7D32',
                pointBorderColor: '#fff',
                pointBorderWidth: 4,
                pointShadowBlur: 15,
                pointShadowColor: 'rgba(46, 125, 50, 0.5)',
                clip: false,
                segment: {
                    borderColor: ctx => ctx.p0DataIndex === undefined && ctx.p1DataIndex === undefined ? 'rgba(0,0,0,0)' : '#2E7D32',
                }
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            layout: {
                padding: {
                    left: 10,
                    right: 10,
                    top: 10,
                    bottom: 10
                }
            },
            animation: {
                duration: 1200,
                easing: 'easeInOutCubic',
                resize: {
                    duration: 0
                },
                animateScale: true,
                animateRotate: true
            },
            interaction: {
                intersect: false,
                mode: 'nearest'
            },
            plugins: {
                legend: { display: false },
                filler: {
                    propagate: true
                },
                tooltip: {
                    enabled: true,
                    backgroundColor: 'rgba(46, 125, 50, 0.95)',
                    titleColor: '#fff',
                    bodyColor: '#fff',
                    borderColor: 'transparent',
                    borderWidth: 0,
                    titleFont: { family: "'Century Gothic Custom', 'Century Gothic', Arial, Helvetica, sans-serif", size: 13, weight: '700' },
                    bodyFont: { family: "'Century Gothic Custom', 'Century Gothic', Arial, Helvetica, sans-serif", size: 12, weight: '600' },
                    padding: 10,
                    cornerRadius: 10,
                    displayColors: false,
                    titleMarginBottom: 4,
                    boxPadding: 4,
                    usePointStyle: true,
                    yAlign: 'top',
                    xAlign: 'center',
                    position: 'nearest',
                    caretPadding: 8,
                    caretSize: 6,
                    shadowColor: 'rgba(0, 0, 0, 0.18)',
                    shadowBlur: 6,
                    shadowOffsetX: 0,
                    shadowOffsetY: 1,
                    borderRadius: 10,
                    external: null,
                    callbacks: {
                        title: function(context) {
                            return 'Date: ' + context[0].label;
                        },
                        label: function(context) {
                            return 'Revenue: ₱' + Number(context.parsed.y).toLocaleString('en-PH', {minimumFractionDigits: 0, maximumFractionDigits: 0});
                        }
                    }
                }
            },
            scales: {
                x: {
                    grid: { 
                        display: true, 
                        color: 'rgba(0,0,0,0.05)', 
                        drawBorder: false, 
                        drawTicks: false, 
                        lineWidth: 1.5,
                        z: 1
                    },
                    ticks: { 
                        color: '#777', 
                        font: { family: "'Century Gothic Custom', 'Century Gothic', Arial, Helvetica, sans-serif", size: 12, weight: '500' },
                        maxRotation: 45,
                        minRotation: 0,
                        padding: 14
                    },
                    title: {
                        display: false
                    }
                },
                y: {
                    grid: { 
                        color: 'rgba(46, 125, 50, 0.12)', 
                        drawBorder: false, 
                        drawTicks: false, 
                        lineWidth: 2,
                        z: 0
                    },
                    ticks: { 
                        color: '#555',
                        font: { family: "'Century Gothic Custom', 'Century Gothic', Arial, Helvetica, sans-serif", size: 13, weight: '500' },
                        callback: function(value, index, ticks) {
                            return createTickLabel(value);
                        },
                        padding: 20,
                        stepSize: 1000,
                        maxTicksLimit: 10
                    },
                    beginAtZero: true,
                    type: 'linear',
                    position: 'left',
                    min: 0,
                    max: maxTickValue
                }
            }
        }
        });
        console.log('✅ Revenue line chart rendered successfully with improved graphics', dailyData.length, 'days of data (COMPLETED ORDERS)');
        
        // Add click event handler to show tooltip on point click
        ctx.addEventListener('click', function(evt) {
            const points = analyticsCharts.revenueChart.getElementsAtEventForMode(evt, 'nearest', { intersect: true }, true);
            if (points.length > 0) {
                // Tooltip will be shown automatically via Chart.js
                console.log('📍 Chart point clicked:', points[0]);
            }
        }, false);
    } catch (error) {
        console.error('❌ Error rendering revenue line chart:', error);
    }
}

function renderConsolidatedChannelChart(channelData) {
    const ctx = document.getElementById('db-donut-chart-overall');
    if (!ctx) {
        console.error('❌ Canvas element db-donut-chart-overall not found!');
        return;
    }
    
    console.log('✅ Found overall channel chart canvas');
    
    // Map order types and FILTER: Only keep Online Orders (Digital, Takeout) and Walk-in
    // REMOVE: Delivery and Social/Promo
    const channelMap = {
        'Walk-in': 'Walk-in',
        'Digital': 'Online Orders',
        'Takeout': 'Online Orders'
        // 'Delivery' - EXCLUDED
        // 'Social / Promo' - EXCLUDED
    };
    
    const channelAgg = {};
    const colors = {
        'Online Orders': '#2E7D32',
        'Walk-in': '#F57C00'
    };
    
    if (channelData && channelData.length > 0) {
        channelData.forEach(ch => {
            const mappedName = channelMap[ch.type];
            if (mappedName) { // Only add if in map (filters out Delivery and Social/Promo)
                if (!channelAgg[mappedName]) {
                    channelAgg[mappedName] = { count: 0, revenue: 0 };
                }
                channelAgg[mappedName].count += ch.count;
                channelAgg[mappedName].revenue += ch.revenue;
            }
        });
    }
    
    const labels = Object.keys(channelAgg).length > 0 ? Object.keys(channelAgg) : ['No Data'];
    const counts = labels.map(label => channelAgg[label]?.count || 0);
    const chartColors = labels.map(label => colors[label] || '#999');
    
    // Calculate percentages
    const total = counts.reduce((a, b) => a + b, 0);
    const percentages = counts.map(c => total > 0 ? ((c / total) * 100).toFixed(1) : 0);

    const overallNoDataNote = document.getElementById('no-data-overall');
    if (overallNoDataNote) {
        overallNoDataNote.style.display = total > 0 ? 'none' : 'block';
    }
    
    // Update legend
    const legend = document.getElementById('legend-overall');
    if (legend) {
        legend.innerHTML = labels.map((label, i) => `
            <div class="cd-legend-item">
                <span class="cd-legend-dot" style="background:${chartColors[i]};"></span>
                <span>${label}</span>
                <strong>${percentages[i]}%</strong>
            </div>
        `).join('');
    }
    
    // Handle zero data
    if (counts.length === 0 || counts.every(c => c === 0)) {
        counts.push(0);
        labels[0] = 'No Data';
        chartColors[0] = '#ddd';
    }
    
    // Destroy previous chart if exists
    if (analyticsCharts.donutChartOverall) {
        analyticsCharts.donutChartOverall.destroy();
    }
    
    // Improve canvas rendering quality for high DPI displays
    const dpr = window.devicePixelRatio || 1;
    const size = 280;
    
    ctx.style.width = size + 'px';
    ctx.style.height = size + 'px';
    ctx.width = size * dpr;
    ctx.height = size * dpr;
    
    const ctx2d = ctx.getContext('2d', { willReadFrequently: false });
    ctx2d.scale(dpr, dpr);
    
    analyticsCharts.donutChartOverall = new Chart(ctx2d, {
        type: 'doughnut',
        data: {
            labels: labels,
            datasets: [{
                data: counts,
                backgroundColor: chartColors,
                borderColor: '#fff',
                borderWidth: 2
            }]
        },
        options: {
            responsive: false,
            maintainAspectRatio: false,
            cutout: '60%',
            animation: {
                duration: 800,
                easing: 'easeInOutQuart'
            },
            plugins: {
                legend: { display: false },
                tooltip: {
                    backgroundColor: 'rgba(255, 255, 255, 0.97)',
                    titleColor: '#1f2937',
                    bodyColor: '#374151',
                    borderColor: 'rgba(46, 125, 50, 0.18)',
                    borderWidth: 1,
                    titleFont: { family: "'Century Gothic Custom', 'Century Gothic', Arial, Helvetica, sans-serif", size: 12, weight: '600' },
                    bodyFont: { family: "'Century Gothic Custom', 'Century Gothic', Arial, Helvetica, sans-serif", size: 12, weight: '500' },
                    padding: 10,
                    cornerRadius: 10,
                    displayColors: true,
                    boxPadding: 4,
                    callbacks: {
                        title: function(context) {
                            return context[0]?.label || '';
                        },
                        label: function(context) {
                            const label = context.label || '';
                            const value = context.parsed || 0;
                            const total = context.dataset.data.reduce((a, b) => a + b, 0);
                            const percent = ((value / total) * 100).toFixed(1);
                            return 'Orders: ' + value + ' (' + percent + '%)';
                        }
                    }
                }
            }
        }
    });
    
    console.log('✅ Consolidated channel chart rendered (Online Orders + Walk-in only)');
}

function renderBranchChannelChart(branchChannelsData, branchName, chartId, legendId) {
    const ctx = document.getElementById(chartId);
    if (!ctx) {
        console.error(`❌ Canvas element ${chartId} not found!`);
        return;
    }
    
    console.log(`✅ Found ${branchName} channel chart canvas`);
    
    const channelMap = {
        'Walk-in': 'Walk-in',
        'Digital': 'Online Orders',
        'Takeout': 'Online Orders'
    };
    
    const colors = {
        'Online Orders': '#2E7D32',
        'Walk-in': '#F57C00'
    };
    
    // Filter data for this branch only
    const branchData = branchChannelsData.filter(d => d.branch === branchName);
    
    const channelAgg = {};
    if (branchData && branchData.length > 0) {
        branchData.forEach(ch => {
            const mappedName = channelMap[ch.type];
            if (mappedName) { // Filter out Delivery and Social/Promo
                if (!channelAgg[mappedName]) {
                    channelAgg[mappedName] = { count: 0, revenue: 0 };
                }
                channelAgg[mappedName].count += ch.count;
                channelAgg[mappedName].revenue += ch.revenue;
            }
        });
    }
    
    const labels = Object.keys(channelAgg).length > 0 ? Object.keys(channelAgg) : ['No Data'];
    const counts = labels.map(label => channelAgg[label]?.count || 0);
    const chartColors = labels.map(label => colors[label] || '#999');
    
    // Calculate percentages
    const total = counts.reduce((a, b) => a + b, 0);
    const percentages = counts.map(c => total > 0 ? ((c / total) * 100).toFixed(1) : 0);

    const branchNoDataMap = {
        'SM Fairview': 'no-data-fairview',
        'SM San Jose del Monte': 'no-data-sjdm'
    };
    const branchNoDataNote = document.getElementById(branchNoDataMap[branchName] || '');
    if (branchNoDataNote) {
        branchNoDataNote.style.display = total > 0 ? 'none' : 'block';
    }
    
    // Update legend
    const legend = document.getElementById(legendId);
    if (legend) {
        legend.innerHTML = labels.map((label, i) => `
            <div class="cd-legend-item">
                <span class="cd-legend-dot" style="background:${chartColors[i]};"></span>
                <span>${label}</span>
                <strong>${percentages[i]}%</strong>
            </div>
        `).join('');
    }
    
    // Handle zero data
    if (counts.length === 0 || counts.every(c => c === 0)) {
        counts.push(0);
        labels[0] = 'No Data';
        chartColors[0] = '#ddd';
    }
    
    // Destroy previous chart if exists
    const chartKey = `donutChart_${branchName.replace(/\s+/g, '_')}`;
    if (analyticsCharts[chartKey]) {
        analyticsCharts[chartKey].destroy();
    }
    
    // Improve canvas rendering quality for high DPI displays
    const dpr = window.devicePixelRatio || 1;
    const size = 280;
    
    ctx.style.width = size + 'px';
    ctx.style.height = size + 'px';
    ctx.width = size * dpr;
    ctx.height = size * dpr;
    
    const ctx2d = ctx.getContext('2d', { willReadFrequently: false });
    ctx2d.scale(dpr, dpr);
    
    analyticsCharts[chartKey] = new Chart(ctx2d, {
        type: 'doughnut',
        data: {
            labels: labels,
            datasets: [{
                data: counts,
                backgroundColor: chartColors,
                borderColor: '#fff',
                borderWidth: 2
            }]
        },
        options: {
            responsive: false,
            maintainAspectRatio: false,
            cutout: '60%',
            animation: {
                duration: 800,
                easing: 'easeInOutQuart'
            },
            plugins: {
                legend: { display: false },
                tooltip: {
                    backgroundColor: 'rgba(255, 255, 255, 0.97)',
                    titleColor: '#1f2937',
                    bodyColor: '#374151',
                    borderColor: 'rgba(46, 125, 50, 0.18)',
                    borderWidth: 1,
                    titleFont: { family: "'Century Gothic Custom', 'Century Gothic', Arial, Helvetica, sans-serif", size: 12, weight: '600' },
                    bodyFont: { family: "'Century Gothic Custom', 'Century Gothic', Arial, Helvetica, sans-serif", size: 12, weight: '500' },
                    padding: 10,
                    cornerRadius: 10,
                    displayColors: true,
                    boxPadding: 4,
                    callbacks: {
                        title: function(context) {
                            return context[0]?.label || '';
                        },
                        label: function(context) {
                            const label = context.label || '';
                            const value = context.parsed || 0;
                            const total = context.dataset.data.reduce((a, b) => a + b, 0);
                            const percent = ((value / total) * 100).toFixed(1);
                            return 'Orders: ' + value + ' (' + percent + '%)';
                        }
                    }
                }
            }
        }
    });
    
    console.log(`✅ ${branchName} channel chart rendered (Online Orders + Walk-in only)`);
}

function renderTopItemsHorizontalChart(topProducts) {
    const canvas = document.getElementById('db-top-items-horizontal');
    const noDataNote = document.getElementById('no-data-top-items');
    if (!canvas) return;

    if (analyticsCharts.topItemsHorizontalChart) {
        analyticsCharts.topItemsHorizontalChart.destroy();
    }

    const ranked = Array.isArray(topProducts)
        ? topProducts
            .map(item => ({
                name: item.name || 'Unnamed Item',
                quantity: Number(item.quantity || 0)
            }))
            .filter(item => item.quantity > 0)
            .sort((a, b) => b.quantity - a.quantity)
            .slice(0, 8)
        : [];

    if (noDataNote) {
        noDataNote.style.display = ranked.length > 0 ? 'none' : 'block';
    }

    if (ranked.length === 0) {
        ranked.push({ name: 'No Data', quantity: 0 });
    }

    const labels = ranked.map(item => item.name);
    const values = ranked.map(item => item.quantity);
    // Use dashboard brand palette from KPI/cards section for visual consistency
    const dashboardBarPalette = [
        '#2E7D32', // green
        '#6B4E9E', // purple
        '#F57C00', // orange
        '#0288D1', // blue
        '#43A047', // light green
        '#8B69C0', // light purple
        '#FFB300', // light orange
        '#29B6F6'  // light blue
    ];
    const colors = ranked.map((_, index) => dashboardBarPalette[index % dashboardBarPalette.length]);

    analyticsCharts.topItemsHorizontalChart = new Chart(canvas, {
        type: 'bar',
        data: {
            labels,
            datasets: [{
                label: 'Orders',
                data: values,
                backgroundColor: colors,
                borderRadius: 8,
                borderSkipped: false,
                barThickness: 18,
                maxBarThickness: 22
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            indexAxis: 'y',
            plugins: {
                legend: { display: false },
                tooltip: {
                    backgroundColor: 'rgba(255, 255, 255, 0.97)',
                    titleColor: '#1f2937',
                    bodyColor: '#374151',
                    borderColor: 'rgba(46, 125, 50, 0.18)',
                    borderWidth: 1,
                    titleFont: { size: 12, weight: '600' },
                    bodyFont: { size: 12, weight: '500' },
                    padding: 10,
                    cornerRadius: 10,
                    boxPadding: 4,
                    callbacks: {
                        title: function(context) {
                            return context[0]?.label || '';
                        },
                        label: function(context) {
                            return `Orders: ${Number(context.parsed.x || 0).toLocaleString()}`;
                        }
                    }
                }
            },
            scales: {
                x: {
                    beginAtZero: true,
                    grid: { color: 'rgba(0,0,0,0.06)', drawBorder: false },
                    ticks: {
                        color: '#6b6b6b',
                        precision: 0,
                        callback: function(value) { return Number(value).toLocaleString(); }
                    }
                },
                y: {
                    grid: { display: false, drawBorder: false },
                    ticks: {
                        color: '#1f2937',
                        font: { size: 12, weight: '400' }
                    }
                }
            }
        }
    });
}

function refreshDashboardCharts() {
    console.log('🔄 Refreshing analytics...');
    loadAnalytics();
}

// Load analytics when dashboard is ready
document.addEventListener('DOMContentLoaded', function() {
    // Initialize month selector with current month
    const monthSelector = document.getElementById('month-selector');
    if (monthSelector) {
        const today = new Date();
        const yearMonth = today.getFullYear() + '-' + String(today.getMonth() + 1).padStart(2, '0');
        monthSelector.value = yearMonth;
        
        // Listen for month changes
        monthSelector.addEventListener('change', function() {
            console.log('📅 Month changed to:', this.value);
            loadAnalytics();
        });
    }

    const branchSelector = document.getElementById('branch-selector');
    if (branchSelector) {
        if (!branchSelector.value) branchSelector.value = 'all';
        selectedBranch = branchSelector.value;
        branchSelector.addEventListener('change', function() {
            selectedBranch = this.value || 'all';
            console.log('🏪 Store filter changed to:', selectedBranch);
            loadAnalytics();
        });
    }
    
    // Wait a bit for the dashboard to initialize, then load analytics
    console.log('📊 Initializing analytics loader...');
    setTimeout(() => {
        console.log('📊 Loading analytics data (COMPLETED ORDERS ONLY)...');
        loadAnalytics();
    }, 800);
});

// Auto-refresh every 30 seconds for real-time updates
setInterval(loadAnalytics, 30000);

// Also refresh when the Refresh button is clicked
function refreshDashboardCharts() {
    console.log('🔄 Manual refresh triggered...');
    loadAnalytics();
}
