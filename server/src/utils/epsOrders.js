import mongoose from '../database/index.js';
import { Order } from '../models/Order.js';
import { sendOrderNotice } from './emails.js';
import { readPayment } from './eps.js';

/* The orders paid with EPS. Only the answer of EPS changes them, never what stands in an address */

const MINUTE = 60 * 1000;
const DAY = 24 * 60 * MINUTE;
const CHECK_EVERY = 2 * MINUTE;
const LOOK_BACK = 3 * DAY; // a payment is not there later than that

/* Asks EPS about the payment and saves the answer: "paid", "waiting", "failed" or "wrong", null when EPS
   does not answer. A payment that failed cancels the order, and with isOver also one that still waits: the
   student left the page of EPS. When the money comes after all, watchPayments finds it */
export async function askAboutPayment(order, isOver = false) {
    const { method, transactionId, mode = 'sandbox' } = order.payment; // before the switch there was only the sandbox
    let answer;
    try {
        answer = await readPayment({ mode, transactionId, total: order.total });
    } catch {
        return null;
    }
    if (answer === 'paid') {
        order.set('payment', { method, transactionId, mode, paidAt: new Date() }); // our database only saves whole fields
        order.status = 'confirmed';
    } else if (order.status === 'pending' && (answer === 'failed' || (isOver && answer === 'waiting'))) {
        order.status = 'cancelled';
    } else {
        return answer;
    }
    await order.save();
    if (answer === 'paid') sendOrderNotice(order);
    return answer;
}

/* A student can pay and close the browser, or pay on an old page of EPS that was still open. Nobody comes
   back then, so the server asks by itself: often in the first hour, later less and less */
export async function checkOpenPayments(lastAsked = new Map()) {
    const now = Date.now();
    const orders = await Order.find({
        'payment.method': 'eps',
        createdAt: mongoose.trusted({ $gte: new Date(now - LOOK_BACK) }),
    });

    for (const order of orders) {
        if (order.payment.paidAt || order.status === 'confirmed') continue;
        const age = now - order.createdAt;
        if (now - (lastAsked.get(order.number) ?? 0) < age / 10) continue;

        lastAsked.set(order.number, now);
        const wasCancelled = order.status === 'cancelled';
        const answer = await askAboutPayment(order, age > DAY);
        if (answer === 'paid' && wasCancelled) {
            console.log(`EPS: the order ${order.number} was cancelled, but it is paid. It is confirmed now`);
        }
    }
}

export function watchPayments() {
    const lastAsked = new Map();
    let isBusy = false;

    async function check() {
        if (isBusy) return;
        isBusy = true;
        await checkOpenPayments(lastAsked).catch((error) => console.error('EPS, open payments:', error.message));
        isBusy = false;
    }
    setInterval(check, CHECK_EVERY).unref();
    check();
}
