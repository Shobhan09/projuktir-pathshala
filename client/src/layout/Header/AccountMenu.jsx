import { useEffect, useRef, useState } from 'react';
import { useLocation } from '../../router/router';
import { useLanguage } from '../../context/LanguageContext';
import { useAccount } from '../../context/AccountContext';
import { headerText } from '../../content/sections';
import { callApi } from '../../services/api';
import { getFirstLetter } from '../../utils/account';
import SmartLink from '../../components/SmartLink/SmartLink';
import './AccountMenu.css';

const CLOSE_AFTER = 200; // the mouse may leave the menu for a moment

/* The name of the visitor who is signed in, with a menu. It opens with the mouse over it, and with a click
   or a tap. After a click it stays open until the next click */
export default function AccountMenu({ user }) {
    const { t } = useLanguage();
    const { signOut } = useAccount();
    const { pathname } = useLocation();
    const [openedBy, setOpenedBy] = useState(null); // null, "mouse" or "click"
    const [photo, setPhoto] = useState(null); // the one of the dashboard. Until it is there: the first letter
    const [isLeaving, setIsLeaving] = useState(false);
    const boxRef = useRef(null);
    const buttonRef = useRef(null);
    const timer = useRef(null);
    const isOpen = openedBy !== null;

    useEffect(() => setOpenedBy(null), [pathname]);

    useEffect(() => {
        let isOld = false;
        callApi('GET', '/account/photo')
            .then((answer) => !isOld && setPhoto(answer.photo))
            .catch(() => {}); // the letter stays
        return () => (isOld = true);
    }, [user.id]);

    // Close with a click anywhere else, or with the Esc key
    useEffect(() => {
        if (!isOpen) return undefined;

        function handleClick(event) {
            if (!boxRef.current.contains(event.target)) setOpenedBy(null);
        }
        function handleKey(event) {
            if (event.key !== 'Escape') return;
            if (boxRef.current.contains(document.activeElement)) buttonRef.current.focus();
            setOpenedBy(null);
        }

        document.addEventListener('click', handleClick);
        document.addEventListener('keydown', handleKey);
        return () => {
            document.removeEventListener('click', handleClick);
            document.removeEventListener('keydown', handleKey);
        };
    }, [isOpen]);

    useEffect(() => () => clearTimeout(timer.current), []);

    /* A finger also "enters", but its tap is a click */
    function handleEnter(event) {
        if (event.pointerType !== 'mouse') return;
        clearTimeout(timer.current);
        setOpenedBy((before) => before ?? 'mouse');
    }

    function handleLeave(event) {
        if (event.pointerType !== 'mouse') return;
        timer.current = setTimeout(() => setOpenedBy((before) => (before === 'mouse' ? null : before)), CLOSE_AFTER);
    }

    async function handleLogOut() {
        setIsLeaving(true);
        try {
            await signOut(); // this menu goes away with it
        } catch {
            setIsLeaving(false);
        }
    }

    return (
        <div
            ref={boxRef}
            className={isOpen ? 'account-menu open' : 'account-menu'}
            onPointerEnter={handleEnter}
            onPointerLeave={handleLeave}
        >
            <button
                ref={buttonRef}
                type="button"
                className="account-menu-button"
                aria-label={`${t(headerText.account)}: ${user.name}`}
                aria-expanded={isOpen}
                onClick={() => setOpenedBy(openedBy === 'click' ? null : 'click')}
            >
                <span className="account-letter">
                    {photo ? <img src={photo} alt="" onError={() => setPhoto(null)} /> : getFirstLetter(user.name)}
                </span>
                <span className="account-first-name">{user.name.split(' ')[0]}</span>
                <i className="fa-solid fa-chevron-down"></i>
            </button>

            <div className="account-menu-box">
                <SmartLink link={headerText.signInLink} className="account-menu-person" onClick={() => setOpenedBy(null)}>
                    <strong>{user.name}</strong>
                    <small>{user.email || user.phone}</small>
                </SmartLink>

                <ul>
                    {getItems(user.role).map((item) => (
                        <li key={item.link}>
                            <SmartLink link={item.link} onClick={() => setOpenedBy(null)}>
                                <i className={item.icon} style={{ color: item.color }}></i>
                                {t(item.text)}
                            </SmartLink>
                        </li>
                    ))}
                </ul>

                <button type="button" className="account-menu-out" disabled={isLeaving} onClick={handleLogOut}>
                    <i className="fa-solid fa-arrow-right-from-bracket"></i>
                    {t(headerText.logOut)}
                </button>
            </div>
        </div>
    );
}

/* Teachers get no certificates, and an admin has only the dashboard */
function getItems(role) {
    const items = headerText.accountMenu;
    if (role === 'student') return items;
    if (role === 'teacher') return items.filter(({ link }) => !link.endsWith('page=certificates'));
    return items.filter(({ link }) => link === '/dashboard');
}
