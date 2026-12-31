import { createContext, useContext, useEffect, useState } from 'react';
import { callApi } from '../services/api';

const AccountContext = createContext();

const HINT = 'pp-dashboard'; // the dashboard has set it for a student: dashboard/app/Site/StudentSession.php

/* Keeps who is signed in for the whole website. "user" is null when nobody is.
   startUser: who was already signed in when the website opened */
export function AccountProvider({ startUser, children }) {
    const [user, setUser] = useState(startUser);

    useEffect(() => {
        const isLeaving = window.location.search.includes('mode=out');
        if (!startUser && !isLeaving && document.cookie.includes(`${HINT}=`)) findInDashboard();
    }, []);

    /* A student who is signed in in the dashboard is signed in here too */
    async function findInDashboard() {
        const answer = await callApi('POST', '/account/from-dashboard').catch(() => null);
        if (answer?.user) setUser(answer.user);
        else if (answer) forgetHint(); // nobody: do not ask on every page
    }

    /* form: { login, password, isRemembered }
       wishlist: the course whose heart was clicked before signing in (optional) */
    async function signIn(form, wishlist) {
        const answer = await callApi('POST', '/account/sign-in', form);
        if (answer.address) return window.location.assign(answer.address); // the account is only in the dashboard
        return start(answer.user, wishlist);
    }

    async function signUp(form, wishlist) {
        const answer = await callApi('POST', '/account/sign-up', form);
        return start(answer.user, wishlist);
    }

    async function start(newUser, wishlist) {
        let answer = { user: newUser };
        if (wishlist && newUser.role === 'student') {
            // Signed in anyway: the heart can be clicked again
            answer = await callApi('PUT', `/account/wishlist/${wishlist}`).catch(() => answer);
        }
        setUser(answer.user);
        return answer.user;
    }

    async function changeWishlist(courseId, isWanted) {
        const answer = await callApi(isWanted ? 'PUT' : 'DELETE', `/account/wishlist/${courseId}`);
        setUser(answer.user);
    }

    /* form: { secret, password }, from the link in the email */
    async function resetPassword(form) {
        const answer = await callApi('POST', '/account/reset-password', form);
        setUser(answer.user);
        return answer.user;
    }

    /* A new teacher: secret is from the link in the email */
    async function verifyEmail(secret) {
        const answer = await callApi('POST', '/account/verify-email', { secret });
        setUser(answer.user);
    }

    /* Sends that link again, also to another address */
    async function sendVerifyEmail(email) {
        const answer = await callApi('POST', '/account/verify-email/send', { email });
        setUser(answer.user);
    }

    async function signOut() {
        await callApi('POST', '/account/sign-out');
        // The dashboard too, when it is open. First that: it would sign the student in here again
        await fetch('/logout', { redirect: 'manual' }).catch(() => {});
        forgetHint();
        setUser(null);
    }

    return (
        <AccountContext.Provider value={{ user, findInDashboard, signIn, signUp, resetPassword, verifyEmail, sendVerifyEmail, signOut, changeWishlist }}>
            {children}
        </AccountContext.Provider>
    );
}

function forgetHint() {
    document.cookie = `${HINT}=; path=/; max-age=0`;
}

export function useAccount() {
    return useContext(AccountContext);
}
