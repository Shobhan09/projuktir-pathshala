import { config } from '../config/env.js';
import { askDashboard, hasDashboard } from './dashboard.js';

/* The settings of EPS. The admin has them in the dashboard: Settings > Payment Gateways (app/Site/EpsSettings.php
   there). Without a dashboard they come from .env.

   { isOn, mode, testers, accounts: { sandbox, live } }
   mode      which account takes new payments: "sandbox" for tests, without real money, or "live"
   testers   the email addresses that may use the sandbox on the real website
   accounts  each { merchantId, storeId, username, password, hashKey }, or null while something is missing */

const KEEP_FOR = 5 * 1000; // a change in the dashboard counts after 5 seconds at most
const FIELDS = ['merchantId', 'storeId', 'username', 'password', 'hashKey'];
const NOTHING = { isOn: false, mode: 'sandbox', testers: [], accounts: {} };

let settings = null;
let loadedAt = 0;
let loading = null;

/* When the dashboard does not answer, the last settings stay. Without any there is no EPS */
export async function getEpsSettings() {
    if (!hasDashboard) return readEnv();
    if (settings && Date.now() - loadedAt < KEEP_FOR) return settings;

    loading ??= askDashboard('/api/site/payment-settings', {})
        .then(({ eps }) => {
            settings = eps;
            loadedAt = Date.now();
        })
        .catch(() => {}) // askDashboard wrote it in the log
        .finally(() => (loading = null));
    await loading;
    return settings ?? NOTHING;
}

/* How this student can pay with EPS now: "live", "sandbox" or null. The sandbox takes no real money, so on the
   real website it would give everybody the courses for nothing: there it is only for the testers */
export async function findEpsMode(user) {
    const { isOn, mode, testers, accounts } = await getEpsSettings();
    if (!isOn || !accounts[mode]) return null;
    if (mode === 'live') return mode;
    return !config.isOnline || testers.includes(user?.email?.toLowerCase()) ? mode : null;
}

function readEnv() {
    const { mode, ...account } = config.eps;
    const isComplete = FIELDS.every((field) => account[field]);
    return { isOn: isComplete, mode, testers: [], accounts: { [mode]: isComplete ? account : null } };
}
