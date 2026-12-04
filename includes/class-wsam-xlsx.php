<?php
/**
 * Minimal Excel (.xlsx) writer — no external libraries.
 *
 * @package WSAM
 * @since   1.8.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WSAM_XLSX
 */
class WSAM_XLSX {

	/**
	 * Stream rows as an .xlsx download and exit. Falls back to CSV when the
	 * server has no ZipArchive.
	 *
	 * @param string $filename     Filename (with .xlsx).
	 * @param array  $headers      Column headers.
	 * @param array  $rows         Rows (ordered arrays).
	 * @param int[]  $numeric_cols Zero-based column indexes to write as 2-decimal numbers.
	 * @param string $sheet_name   Worksheet name.
	 */
	public static function output( $filename, array $headers, array $rows, array $numeric_cols = array(), $sheet_name = 'Sheet1' ) {
		if ( ! class_exists( 'ZipArchive' ) ) {
			WSAM_CSV::output( preg_replace( '/\.xlsx$/i', '.csv', $filename ), $headers, $rows );
		}

		if ( ! function_exists( 'wp_tempnam' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		$tmp = wp_tempnam( 'wsam-xlsx' );
		$zip = new ZipArchive();
		if ( true !== $zip->open( $tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE ) ) {
			WSAM_CSV::output( preg_replace( '/\.xlsx$/i', '.csv', $filename ), $headers, $rows );
		}

		$sheet_name = self::xml( substr( preg_replace( '/[\\\\\/\?\*\[\]:]/', '', $sheet_name ), 0, 31 ) );

		$zip->addFromString(
			'[Content_Types].xml',
			'<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
			. '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
			. '<Default Extension="xml" ContentType="application/xml"/>'
			. '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
			. '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
			. '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
			. '</Types>'
		);
		$zip->addFromString(
			'_rels/.rels',
			'<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
			. '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
			. '</Relationships>'
		);
		$zip->addFromString(
			'xl/workbook.xml',
			'<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
			. '<sheets><sheet name="' . $sheet_name . '" sheetId="1" r:id="rId1"/></sheets>'
			. '</workbook>'
		);
		$zip->addFromString(
			'xl/_rels/workbook.xml.rels',
			'<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
			. '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
			. '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
			. '</Relationships>'
		);
		// Styles: 0 = default, 1 = bold header, 2 = #,##0.00 number.
		$zip->addFromString(
			'xl/styles.xml',
			'<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
			. '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
			. '<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
			. '<fill><patternFill patternType="solid"><fgColor rgb="FFF0F0F1"/><bgColor indexed="64"/></patternFill></fill></fills>'
			. '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
			. '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
			. '<cellXfs count="3">'
			. '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
			. '<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/>'
			. '<xf numFmtId="4" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
			. '</cellXfs>'
			. '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
			. '</styleSheet>'
		);

		// Column widths from content length.
		$widths = array();
		foreach ( array_merge( array( $headers ), $rows ) as $row ) {
			foreach ( array_values( $row ) as $i => $v ) {
				$len          = function_exists( 'mb_strlen' ) ? mb_strlen( (string) $v ) : strlen( (string) $v );
				$widths[ $i ] = min( 60, max( isset( $widths[ $i ] ) ? $widths[ $i ] : 8, $len + 2 ) );
			}
		}
		$cols = '<cols>';
		foreach ( $widths as $i => $w ) {
			$cols .= '<col min="' . ( $i + 1 ) . '" max="' . ( $i + 1 ) . '" width="' . $w . '" customWidth="1"/>';
		}
		$cols .= '</cols>';

		$xml  = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
		$xml .= '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">';
		$xml .= '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>';
		$xml .= $cols . '<sheetData>';
		$xml .= self::row_xml( 1, $headers, array(), 1 );
		$r = 2;
		foreach ( $rows as $row ) {
			$xml .= self::row_xml( $r++, $row, $numeric_cols, 0 );
		}
		$xml .= '</sheetData>';
		if ( $headers ) {
			$xml .= '<autoFilter ref="A1:' . self::col( count( $headers ) - 1 ) . max( 1, $r - 1 ) . '"/>';
		}
		$xml .= '</worksheet>';
		$zip->addFromString( 'xl/worksheets/sheet1.xml', $xml );
		$zip->close();

		nocache_headers();
		header( 'Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' );
		header( 'Content-Disposition: attachment; filename=' . sanitize_file_name( $filename ) );
		header( 'Content-Length: ' . filesize( $tmp ) );
		readfile( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		@unlink( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors,WordPress.WP.AlternativeFunctions.unlink_unlink
		exit;
	}

	/**
	 * One <row> element.
	 *
	 * @param int   $r            Row number (1-based).
	 * @param array $cells        Values.
	 * @param int[] $numeric_cols Numeric column indexes.
	 * @param int   $style        Style for text cells.
	 * @return string
	 */
	private static function row_xml( $r, array $cells, array $numeric_cols, $style ) {
		$out = '<row r="' . $r . '">';
		foreach ( array_values( $cells ) as $i => $v ) {
			$ref = self::col( $i ) . $r;
			if ( is_int( $v ) ) {
				$out .= '<c r="' . $ref . '"><v>' . $v . '</v></c>';
			} elseif ( in_array( $i, $numeric_cols, true ) && is_numeric( $v ) ) {
				$out .= '<c r="' . $ref . '" s="2"><v>' . round( (float) $v, 2 ) . '</v></c>';
			} else {
				$s    = $style ? ' s="' . (int) $style . '"' : '';
				$out .= '<c r="' . $ref . '" t="inlineStr"' . $s . '><is><t xml:space="preserve">' . self::xml( (string) $v ) . '</t></is></c>';
			}
		}
		return $out . '</row>';
	}

	/**
	 * Zero-based column index to letters (0 => A).
	 *
	 * @param int $i Index.
	 * @return string
	 */
	private static function col( $i ) {
		$s = '';
		for ( $i = (int) $i + 1; $i > 0; $i = intdiv( $i - 1, 26 ) ) {
			$s = chr( 65 + ( ( $i - 1 ) % 26 ) ) . $s;
		}
		return $s;
	}

	/**
	 * Escape text for XML and strip characters XML cannot hold.
	 *
	 * @param string $s Text.
	 * @return string
	 */
	private static function xml( $s ) {
		$s = preg_replace( '/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', (string) $s );
		return htmlspecialchars( (string) $s, ENT_QUOTES | ENT_XML1, 'UTF-8' );
	}
}
