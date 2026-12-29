import { createContext, useContext, useState } from 'react';
import { callApi } from '../services/api';

const AccountContext = createContext();

/* Keeps who is signed in for the whole website. "user" is null when nobody is.
   startUser: who was already signed in when the website opened */
export function AccountProvider({ startUser, children }) {
    const [user, setUser] = useState(startUser);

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

    async function signOut() {
        await callApi('POST', '/account/sign-out');
        fetch('/logout', { redirect: 'manual' }).catch(() => {}); // the dashboard too, when it is open
        setUser(null);
    }

    return (
        <AccountContext.Provider value={{ user, signIn, signUp, resetPassword, signOut, changeWishlist }}>
            {children}
        </AccountContext.Provider>
    );
}

export function useAccount() {
    return useContext(AccountContext);
}
