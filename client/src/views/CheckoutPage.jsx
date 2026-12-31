'use client';

import { useEffect, useState } from 'react';
import { useLocation, useNavigate } from '../router/router';
import { useLanguage } from '../context/LanguageContext';
import { useAccount } from '../context/AccountContext';
import { useCart } from '../context/CartContext';
import { cartPage, checkoutPage } from '../content/sections';
import { whenFilled } from '../content/siteData';
import { useForm } from '../hooks/useForm';
import { usePageTitle } from '../hooks/usePageTitle';
import { callApi } from '../services/api';
import { findMode } from '../utils/courses';
import { isPhoneNumber } from '../utils/validation';
import Button from '../components/Button/Button';
import Container from '../components/Container/Container';
import FormField from '../components/FormField/FormField';
import FormRow from '../components/FormField/FormRow';
import PageTitle from '../components/PageTitle/PageTitle';
import Section from '../components/Section/Section';
import SmartLink from '../components/SmartLink/SmartLink';
import CouponField from '../sections/orders/CouponField/CouponField';
import OrderSummary from '../sections/orders/OrderSummary/OrderSummary';
import PaymentChoice from '../sections/orders/PaymentChoice/PaymentChoice';
import { EmptyCart } from './CartPage';
import './CheckoutPage.css';

let errors; // the texts of the mistakes
whenFilled(() => (errors = checkoutPage.errors));

const rules = {
    name: (value) => (value.trim().length >= 2 ? null : errors.name),
    phone: (value) => (isPhoneNumber(value) ? null : errors.phone),
};

/* Only for signed in students, see app/checkout/page.jsx
   payments: { methods, tests }, how the student can pay now */
export default function CheckoutPage({ payments }) {
    const { t } = useLanguage();
    const { items } = useCart();
    usePageTitle(checkoutPage.pageTitle);

    return (
        <Section background="light">
            <Container>
                <PageTitle title={t(checkoutPage.title)} />
                {items.length > 0 ? <Checkout items={items} payments={payments} /> : <EmptyCart />}
            </Container>
        </Section>
    );
}

function Checkout({ items, payments }) {
    const { t } = useLanguage();
    const { user } = useAccount();
    const { cart, emptyCart } = useCart();
    const navigate = useNavigate();
    const isBackFromEps = new URLSearchParams(useLocation().search).get('payment') === 'failed';
    const methods = checkoutPage.paymentMethods.filter(({ id }) => !payments || payments.methods.includes(id));
    const [method, setMethod] = useState(methods[0]);
    const [coupon, setCoupon] = useState(null); // { code, discount }
    const [message, setMessage] = useState(isBackFromEps ? checkoutPage.paymentFailed : null); // why it did not work
    const [isSending, setIsSending] = useState(false);

    // "Back" from the page of EPS can show this page as it was left
    useEffect(() => {
        const wakeUp = (event) => event.persisted && setIsSending(false);
        window.addEventListener('pageshow', wakeUp);
        return () => window.removeEventListener('pageshow', wakeUp);
    }, []);

    const total = items.reduce((sum, { price }) => sum + price, 0) - (coupon?.discount || 0);
    const isFree = total === 0;
    const form = useForm({ name: user.name, phone: user.phone }, rules);

    async function sendOrder(values) {
        setMessage(null);
        setIsSending(true);
        const { order, payUrl } = await callApi('POST', '/orders', {
            ...values,
            method: method?.id,
            items: cart,
            coupon: coupon?.code,
            total,
        });
        if (payUrl) {
            window.location.assign(payUrl); // EPS or bKash. The cart stays until the payment is there: OrdersPage.jsx
            return;
        }
        navigate('/orders', { state: { newOrder: order.number }, replace: true });
        emptyCart();
    }

    return (
        <form
            className="order-layout"
            onSubmit={form.handleSubmit(sendOrder, (error) => {
                setMessage(error?.text);
                setIsSending(false);
            })}
            noValidate
        >
            <div>
                <div className="order-box">
                    <h2>{t(checkoutPage.studentTitle)}</h2>
                    <FormRow>
                        <FormField
                            label={t(checkoutPage.name)}
                            icon="fa-regular fa-user"
                            autoComplete="name"
                            required
                            {...form.field('name')}
                        />
                        <FormField
                            label={t(checkoutPage.phone)}
                            icon="fa-solid fa-mobile-screen"
                            type="tel"
                            autoComplete="tel"
                            required
                            {...form.field('phone')}
                        />
                    </FormRow>
                </div>

                {!isFree && (
                    <div className="order-box">
                        <h2>{t(checkoutPage.paymentTitle)}</h2>
                        {method ? (
                            <PaymentChoice methods={methods} method={method} tests={payments?.tests} onChange={setMethod} />
                        ) : (
                            <p>{t(checkoutPage.noMethod)}</p>
                        )}
                    </div>
                )}
            </div>

            <OrderSummary
                items={items}
                coupon={coupon}
                list={
                    <ul className="checkout-items">
                        {items.map((item) => (
                            <CheckoutItem key={item.course.id} item={item} />
                        ))}
                    </ul>
                }
            >
                <CouponField cart={cart} coupon={coupon} onChange={setCoupon} />

                {message && (
                    <p className="checkout-error" role="alert">
                        {t(message)}
                    </p>
                )}
                {(isFree || method) && (
                    <Button type="submit" color="red" iconFirst="fa-solid fa-lock" isBusy={isSending}>
                        {t(isSending ? checkoutPage.processing : isFree ? checkoutPage.orderButton : method.button)}
                    </Button>
                )}

                <p className="checkout-terms">
                    {t(checkoutPage.terms)}{' '}
                    {checkoutPage.termsLinks.map((item, index) => (
                        <span key={item.link}>
                            {index > 0 && ', '}
                            <SmartLink link={item.link}>{t(item.text)}</SmartLink>
                        </span>
                    ))}
                </p>
            </OrderSummary>
        </form>
    );
}

function CheckoutItem({ item }) {
    const { t, formatNumber } = useLanguage();
    const { course, mode, price } = item;
    const { name } = findMode(mode);

    return (
        <li>
            <span>
                {course.title}
                <small>{t(name)}</small>
            </span>
            <b>{price === 0 ? t(cartPage.free) : `৳${formatNumber(price)}`}</b>
        </li>
    );
}
