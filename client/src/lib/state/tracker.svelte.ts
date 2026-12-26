/**
 * Whether the analytics tracker started in this document. It keeps running until the document is loaded again, so a
 * page that holds a key must not open in the same one (see AnalyticsScripts).
 *
 * @author Claude
 */
class Tracker
{
    /** Whether the script was added to a page since the document loaded. */
    hasStarted = $state( false );
}

/**
 * State of the analytics tracker, shared by the links to the pages that hold keys.
 *
 * @author Claude
 */
export const tracker = new Tracker();
