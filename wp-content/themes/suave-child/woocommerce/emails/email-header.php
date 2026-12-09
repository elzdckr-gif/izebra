<?php
/**
 * Email Header — Modern iZebra.pl Aqua Splash (#00A8B5) light header.
 */
defined( 'ABSPATH' ) || exit;

$logo_url = get_stylesheet_directory_uri() . '/assets/images/logo-izebra-aqua.png';
$logo_h   = 46;
$logo_w   = 160;
$logo_dim = @getimagesize( get_stylesheet_directory() . '/assets/images/logo-izebra-aqua.png' );
if ( $logo_dim && ! empty( $logo_dim[1] ) ) {
	$logo_w = (int) round( $logo_h * $logo_dim[0] / $logo_dim[1] );
}
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta http-equiv="Content-Type" content="text/html; charset=<?php bloginfo( 'charset' ); ?>" />
	<meta content="width=device-width, initial-scale=1.0" name="viewport">
	<?php
$iz_mail_title = trim( preg_replace( '/[\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}\x{2B00}-\x{2BFF}\x{FE0F}\x{200D}]/u', '', (string) get_bloginfo( 'name', 'display' ) ) );
$iz_mail_title = trim( preg_replace( '/\s{2,}/u', ' ', $iz_mail_title ) );
?>
	<title><?php echo esc_html( '' !== $iz_mail_title ? $iz_mail_title : 'iZebra.pl' ); ?></title>
</head>
<body <?php echo is_rtl() ? 'rightmargin' : 'leftmargin'; ?>="0" marginwidth="0" topmargin="0" marginheight="0" offset="0">
	<div id="wrapper" dir="<?php echo is_rtl() ? 'rtl' : 'ltr'; ?>">
		<table border="0" cellpadding="0" cellspacing="0" height="100%" width="100%">
			<tr>
				<td align="center" valign="top" style="padding: 28px 12px;">
					<table border="0" cellpadding="0" cellspacing="0" width="600" id="template_container" style="background-color:#FFFFFF;border:1px solid #E5E7EB;border-radius:12px;overflow:hidden;max-width:600px;width:100%;">
						<tr>
							<td align="center" valign="top">
								<!-- Light Aqua Splash Header -->
								<table border="0" cellpadding="0" cellspacing="0" width="100%" id="template_header" style="background-color:#F0FAFB;border-bottom:3px solid #00A8B5;">
									<tr>
										<td id="header_wrapper" style="padding:24px 32px;text-align:center;">
											<div style="margin-bottom:14px;">
												<a href="<?php echo esc_url( home_url( '/' ) ); ?>" style="text-decoration:none;display:inline-block;">
													<img src="<?php echo esc_url( $logo_url ); ?>" alt="iZebra.pl – Drukarnia internetowa" width="<?php echo (int) $logo_w; ?>" height="<?php echo (int) $logo_h; ?>" style="width:<?php echo (int) $logo_w; ?>px;height:<?php echo (int) $logo_h; ?>px;border:0;display:inline-block;" />
												</a>
											</div>
											<h1 style="margin:0;color:#111827;font-family:'Helvetica Neue',Helvetica,Arial,sans-serif;font-size:21px;font-weight:700;line-height:1.3;text-align:center;">
												<?php echo esc_html( $email_heading ); ?>
											</h1>
										</td>
									</tr>
								</table>
							</td>
						</tr>
						<tr>
							<td align="center" valign="top">
								<!-- Body -->
								<table border="0" cellpadding="0" cellspacing="0" width="100%" id="template_body">
									<tr>
										<td valign="top" id="body_content" style="background-color:#FFFFFF;">
											<table border="0" cellpadding="24" cellspacing="0" width="100%">
												<tr>
													<td valign="top" style="padding:28px 32px 20px;">
														<div id="body_content_inner" style="color:#1F2937;font-family:'Helvetica Neue',Helvetica,Arial,sans-serif;font-size:14px;line-height:1.6;text-align:left;">
