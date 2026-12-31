import { useLanguage } from '../../../context/LanguageContext';
import { batches, pageText } from '../../../content/sections';
import { findType, getBatches, getPrices, isSelfPaced } from '../../../utils/courses';
import Button from '../../../components/Button/Button';
import ContentBlock from '../../../components/ContentBlock/ContentBlock';
import './Batches.css';

/* onEnroll gets "online", "offline" or "recorded" */
export default function Batches({ course, onEnroll }) {
    const { t } = useLanguage();
    const selfPaced = isSelfPaced(course);
    const list = selfPaced ? [] : getBatches(course);

    return (
        <ContentBlock
            id="batches"
            icon="fa-solid fa-calendar-check"
            title={t(batches.title)}
            text={t(selfPaced ? batches.selfPaced.text : list.length > 0 ? batches.text : batches.closed.text)}
        >
            {!selfPaced && list.length === 0 && <Button link="/contact">{t(batches.closed.button)}</Button>}
            <div className="batches">
                {selfPaced ? (
                    <SelfPacedBatch course={course} onEnroll={() => onEnroll('recorded')} />
                ) : (
                    list.map((batch) => (
                        <Batch
                            key={batch.number ?? batch.id}
                            batch={batch}
                            course={course}
                            onBook={() => onEnroll(batch.id)}
                        />
                    ))
                )}
            </div>
        </ContentBlock>
    );
}

function Batch({ batch, course, onBook }) {
    const { t, formatNumber } = useLanguage();
    const takenSeats = 100 - (batch.seatsLeft / batch.seats) * 100; // percent
    const isOpen = batch.status === 'open';

    return (
        <div className="batch">
            <span className={`course-type ${batch.type}`}>
                {batch.type === 'offline' && <i className="fa-solid fa-school"></i>}
                {t(batch.name)}
            </span>
            {batch.number && (
                <p className="batch-number">
                    <b>
                        {t(batches.batchText)} {batch.number}
                    </b>
                    <span className={isOpen ? 'open' : ''}>{t(batches[`${batch.status}Text`])}</span>
                </p>
            )}
            <h3>{t(batch.title)}</h3>

            <ul>
                {batch.startDate && (
                    <li>
                        <i className="fa-regular fa-calendar"></i>
                        {t(batches.startText)}: <b>{t(batch.startDate)}</b>
                    </li>
                )}
                {batch.time && (
                    <li>
                        <i className="fa-regular fa-clock"></i>
                        {t(batch.time)}
                    </li>
                )}
                {batch.support?.map((time) => (
                    <li key={time.en}>
                        <i className="fa-solid fa-headset"></i>
                        {t(batches.supportText)}: {t(time)}
                    </li>
                ))}
                {batch.admissionEnds && (
                    <li>
                        <i className="fa-solid fa-hourglass-half"></i>
                        {t(batches.lastDayText)}: <b>{t(batch.admissionEnds)}</b>
                    </li>
                )}
                <li>
                    <i className="fa-solid fa-tag"></i>
                    <b>৳{formatNumber(getPrices(course, batch.id).price)}</b>
                </li>
            </ul>

            {batch.seats && (
                <>
                    <div className="batch-seats">
                        <span>
                            <b>{formatNumber(batch.seatsLeft)}</b> {t(batches.seatsLeftText)}
                        </span>
                        <span>
                            {formatNumber(batch.seats)} {t(batches.seatsTotalText)}
                        </span>
                    </div>
                    <div className="batch-seats-bar">
                        <span style={{ width: `${takenSeats}%` }}></span>
                    </div>
                </>
            )}

            {isOpen ? (
                <Button color={batch.id === 'online' ? 'red' : 'primary'} onClick={onBook}>
                    {t(batches.bookText)}
                </Button>
            ) : (
                <Button color="outline" link="/contact">
                    {t(batches.closed.button)}
                </Button>
            )}
        </div>
    );
}

/* Recorded classes and free courses start at any time */
function SelfPacedBatch({ course, onEnroll }) {
    const { t, formatNumber } = useLanguage();
    const { selfPaced } = batches;
    const type = findType(course.type === 'free' ? 'free' : 'video');
    const { price } = course;

    return (
        <div className="batch">
            <span className={`course-type ${type.id}`}>
                <i className={type.icon}></i>
                {t(type.name)}
            </span>
            <h3>{t(selfPaced.title)}</h3>

            <ul>
                <li>
                    <i className="fa-solid fa-play"></i>
                    {t(selfPaced.start)}
                </li>
                <li>
                    <i className="fa-solid fa-infinity"></i>
                    {t(selfPaced.access)}
                </li>
                <li>
                    <i className="fa-solid fa-tag"></i>
                    <b>{price === 0 ? t(pageText.free) : `৳${formatNumber(price)}`}</b>
                </li>
            </ul>

            <Button color="red" onClick={onEnroll}>
                {t(selfPaced.button)}
            </Button>
        </div>
    );
}
