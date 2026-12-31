import { useLanguage } from '../../../context/LanguageContext';
import { checkoutPage } from '../../../content/sections';
import './PaymentChoice.css';

/* The student chooses cash, bKash or EPS. Under EPS are the cards and wallets its page can take
   tests: the ones that take no real money, the admin chose the sandbox */
export default function PaymentChoice({ methods, method, tests = [], onChange }) {
    const { t } = useLanguage();

    return (
        <div>
            <p className="payment-question">{t(checkoutPage.chooseMethod)}</p>
            <div className="payment-choice">
                {methods.map((item) => (
                    <div
                        key={item.id}
                        className={item.id === method.id ? 'payment-method active' : 'payment-method'}
                        style={{ '--method': item.color }}
                    >
                        <button type="button" aria-pressed={item.id === method.id} onClick={() => onChange(item)}>
                            <i className={item.id === method.id ? 'fa-solid fa-circle-dot' : 'fa-regular fa-circle'}></i>
                            <span>
                                <b>{t(item.name)}</b>
                                <small>{t(item.text)}</small>
                                {tests.includes(item.id) && <em>{t(checkoutPage.testNote)}</em>}
                            </span>
                            <img src={item.logo} alt="" />
                        </button>

                        {item.services && (
                            <div className="payment-services">
                                <p>{t(checkoutPage.servicesTitle)}</p>
                                <ul>
                                    {item.services.map(({ name, image }) => (
                                        <li key={name} title={name}>
                                            <img src={image} alt={name} loading="lazy" />
                                        </li>
                                    ))}
                                </ul>
                            </div>
                        )}
                    </div>
                ))}
            </div>
        </div>
    );
}
