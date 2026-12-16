<?php
/**
 * Email Styles — Pantone Aqua Splash (#00A8B5) & clean card layout without italics.
 */
defined( 'ABSPATH' ) || exit;
?>
body {
	background-color: #F6F8FA;
	padding: 0;
	margin: 0;
	-webkit-text-size-adjust: none;
}

#wrapper {
	background-color: #F6F8FA;
	margin: 0;
	padding: 0;
	width: 100%;
	font-family: "Helvetica Neue", Helvetica, Roboto, Arial, sans-serif;
}

#template_container {
	background-color: #FFFFFF;
	border: 1px solid #E5E7EB;
	border-radius: 12px;
}

#template_header {
	background-color: #F0FAFB;
	color: #111827;
	border-bottom: 3px solid #00A8B5;
}

#template_header h1 {
	color: #111827;
}

#body_content_inner {
	color: #1F2937;
	font-size: 14px;
	line-height: 1.6;
}

h2 {
	color: #111827;
	display: block;
	font-family: "Helvetica Neue", Helvetica, Roboto, Arial, sans-serif;
	font-size: 17px;
	font-weight: 700;
	line-height: 1.35;
	margin: 20px 0 10px;
	padding-bottom: 6px;
	border-bottom: 2px solid #B2EBF2;
	text-align: left;
}

h3 {
	color: #008B99;
	display: block;
	font-family: "Helvetica Neue", Helvetica, Roboto, Arial, sans-serif;
	font-size: 14.5px;
	font-weight: 700;
	line-height: 1.35;
	margin: 14px 0 6px;
}

a {
	color: #008B99;
	font-weight: 600;
	text-decoration: underline;
	word-break: break-all;
	overflow-wrap: anywhere;
}

a.button,
.button {
	display: inline-block;
	background-color: #00A8B5;
	color: #FFFFFF !important;
	border: 1px solid #00A8B5;
	border-radius: 6px;
	padding: 10px 18px;
	font-weight: 700;
	text-decoration: none !important;
}

table.td {
	table-layout: fixed !important;
	width: 100% !important;
	max-width: 100% !important;
}

.td {
	color: #1F2937;
	border: 1px solid #E5E7EB;
	vertical-align: middle;
}

#body_content_inner img,
table.td img {
	max-height: 28px !important;
	width: auto !important;
	height: auto !important;
	vertical-align: middle !important;
	display: inline-block !important;
}

#header_wrapper img {
	max-height: 46px !important;
	width: auto !important;
}

table.td th,
table.td td {
	border: 1px solid #E5E7EB;
	padding: 10px 12px;
	word-break: break-all;
	overflow-wrap: anywhere;
	word-wrap: break-word;
}

table.td a {
	word-break: break-all;
	overflow-wrap: anywhere;
	word-wrap: break-word;
}

table.td thead th {
	background-color: #F6F8FA;
	color: #111827;
	font-weight: 700;
}

.address,
address.address {
	padding: 14px 16px !important;
	color: #1F2937 !important;
	background-color: #F0FAFB !important;
	border: 1px solid #B2EBF2 !important;
	border-radius: 8px !important;
	font-style: normal !important;
	line-height: 1.55 !important;
}

.link {
	color: #008B99;
}

.wc-item-meta {
	font-size: 12.5px;
	color: #4B5563;
	margin: 6px 0 0;
	padding: 0 0 0 14px;
}

.wc-item-meta li {
	margin: 2px 0;
}

table.td th,
table.td td,
.wc-item-meta li {
	font-family: "Helvetica Neue", Helvetica, Roboto, Arial, sans-serif;
	font-size: 14px;
	line-height: 1.5;
}

.wc-item-meta {
	list-style: none;
	padding: 0;
}

.wc-item-meta li p,
.wc-item-meta li strong {
	display: inline;
	margin: 0;
}

