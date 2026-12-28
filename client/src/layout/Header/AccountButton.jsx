import { useLanguage } from '../../context/LanguageContext';
import { useAccount } from '../../context/AccountContext';
import { headerText } from '../../content/sections';
import Button from '../../components/Button/Button';
import SmartLink from '../../components/SmartLink/SmartLink';
import AccountMenu from './AccountMenu';
import './AccountButton.css';

/* "Sign in", or the menu of the visitor who is signed in.
   Phones show only the round icon, bigger screens show the button. */
export default function AccountButton() {
    const { t } = useLanguage();
    const { user } = useAccount();

    if (user) return <AccountMenu user={user} />;

    return (
        <>
            <SmartLink
                link={headerText.signInLink}
                className="icon-button account-icon"
                aria-label={t(headerText.account)}
            >
                <i className="fa-regular fa-user"></i>
            </SmartLink>

            <Button link={headerText.signInLink} size="small" className="sign-in-button">
                {t(headerText.signIn)}
            </Button>
        </>
    );
}
