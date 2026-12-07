/**
 * Pied de page : badge d'état des horaires d'accueil (« Ouvert · ferme à 18 h »).
 *
 * Calculé dans le navigateur, à l'heure du site (`data-timezone`) : le cache de
 * page figerait un calcul PHP. Horaires dans `data-schedule` (numéro ISO du jour →
 * `{ day, open, close, open_label, close_label }`, minutes depuis minuit, heures
 * déjà mises en forme), textes traduits dans `data-open`, `data-opens-today`,
 * `data-opens-tomorrow`, `data-opens-later` (cf. `partials/footer/contact.twig`).
 *
 * Le badge est rendu `hidden` : sans JS, ou sans aucun jour ouvert, il reste masqué.
 * Contenu fixé au chargement, pas de région `aria-live` : rien n'est annoncé.
 */
const ISO_DAYS = { Mon: 1, Tue: 2, Wed: 3, Thu: 4, Fri: 5, Sat: 6, Sun: 7 };

/** Jour ISO (1 = lundi) et minutes depuis minuit, dans le fuseau donné. */
const now = ( timeZone ) => {
	let parts;

	try {
		parts = new Intl.DateTimeFormat( 'en-GB', {
			timeZone,
			weekday: 'short',
			hour: '2-digit',
			minute: '2-digit',
			hourCycle: 'h23',
		} ).formatToParts( new Date() );
	} catch {
		// Fuseau inconnu du navigateur (décalage « +01:00 » des réglages) : heure locale.
		const date = new Date();

		return { day: ( ( date.getDay() + 6 ) % 7 ) + 1, minutes: date.getHours() * 60 + date.getMinutes() };
	}

	const value = ( type ) => parts.find( ( part ) => part.type === type )?.value;

	return { day: ISO_DAYS[ value( 'weekday' ) ], minutes: Number( value( 'hour' ) ) * 60 + Number( value( 'minute' ) ) };
};

/** Texte du badge, ou chaîne vide si aucun jour n'est ouvert. */
const statusText = ( badge, schedule, { day, minutes } ) => {
	const today = schedule[ day ];

	if ( today?.open !== undefined && minutes >= today.open && minutes < today.close ) {
		return badge.dataset.open.replace( '%s', today.close_label );
	}

	if ( today?.open !== undefined && minutes < today.open ) {
		return badge.dataset.opensToday.replace( '%s', today.open_label );
	}

	// Prochain jour ouvert, dans les sept jours qui suivent.
	for ( let offset = 1; offset <= 7; offset++ ) {
		const next = schedule[ ( ( day - 1 + offset ) % 7 ) + 1 ];

		if ( next?.open === undefined ) {
			continue;
		}

		return 1 === offset
			? badge.dataset.opensTomorrow.replace( '%s', next.open_label )
			: badge.dataset.opensLater.replace( '%1$s', next.day ).replace( '%2$s', next.open_label );
	}

	return '';
};

document.querySelectorAll( '.footer-contact__status' ).forEach( ( badge ) => {
	let schedule;

	try {
		schedule = JSON.parse( badge.dataset.schedule || '{}' );
	} catch {
		return;
	}

	const text = statusText( badge, schedule, now( badge.dataset.timezone ) );

	if ( text ) {
		badge.textContent = text;
		badge.hidden = false;
	}
} );
