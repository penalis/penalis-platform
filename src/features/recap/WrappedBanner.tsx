/**
 * Seasonal Penalis Wrapped highlight banner rendered on Ringkasan for active writers.
 */

import { Icon } from '../../components/icons';

export function WrappedBanner({
  year,
  onOpen,
}: {
  year: number;
  onOpen: () => void;
}) {
  return (
    <section className="penalis-wrapped-banner" aria-label={`Penalis Wrapped ${year}`}>
      <div className="penalis-wrapped-banner__content">
        <span className="penalis-wrapped-banner__eyebrow">
          <Icon name="sparkles" />
          <span>Penalis Wrapped {year}</span>
        </span>
        <h3 className="penalis-wrapped-banner__title">
          Kilas balik perjalanan menulismu di {year} sudah siap!
        </h3>
        <p className="penalis-wrapped-banner__desc">
          Lihat ringkasan karya terbit, jumlah pembaca, julukan menulismu, lalu bagikan ke Instagram Story.
        </p>
      </div>
      <div className="penalis-wrapped-banner__actions">
        <button
          type="button"
          className="penalis-button penalis-button--primary"
          onClick={onOpen}
        >
          Buka Penalis Wrapped
        </button>
      </div>
    </section>
  );
}
