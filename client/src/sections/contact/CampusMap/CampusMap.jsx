import { useLanguage } from '../../../context/LanguageContext';
import { campusMap } from '../../../content/sections';
import Section from '../../../components/Section/Section';
import Container from '../../../components/Container/Container';
import SectionTitle from '../../../components/SectionTitle/SectionTitle';
import './CampusMap.css';

export default function CampusMap() {
    const { t } = useLanguage();

    return (
        <Section id="map">
            <Container>
                <SectionTitle title={t(campusMap.title)} text={t(campusMap.text)} />

                <div className="campus-map">
                    <iframe
                        title={t(campusMap.title)}
                        src={campusMap.map}
                        loading="lazy"
                        referrerPolicy="no-referrer-when-downgrade"
                        allowFullScreen
                    ></iframe>
                </div>
            </Container>
        </Section>
    );
}
