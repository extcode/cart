#
# Table structure for table 'tx_cart_domain_model_order_item'
#
CREATE TABLE tx_cart_domain_model_order_item (
    cart_pid int(11) DEFAULT '0' NOT NULL,

    fe_user int(11) unsigned DEFAULT '0',

    billing_address int(11) unsigned DEFAULT '0' NOT NULL,
    shipping_address int(11) unsigned DEFAULT '0' NOT NULL,

    order_number varchar(255) DEFAULT '' NOT NULL,
    order_date int(11) unsigned DEFAULT '0' NOT NULL,
    order_pdfs int(11) unsigned DEFAULT '0',
    invoice_number varchar(255) DEFAULT '' NOT NULL,
    invoice_date int(11) unsigned DEFAULT '0' NOT NULL,
    invoice_pdfs int(11) unsigned DEFAULT '0',
    delivery_number varchar(255) DEFAULT '' NOT NULL,
    delivery_date int(11) unsigned DEFAULT '0' NOT NULL,
    delivery_pdfs int(11) unsigned DEFAULT '0',

    currency varchar(255) DEFAULT '' NOT NULL,
    currency_code varchar(255) DEFAULT '' NOT NULL,
    currency_sign varchar(255) DEFAULT '' NOT NULL,
    currency_translation varchar(255) DEFAULT '' NOT NULL,
    gross decimal(17,5) DEFAULT '0.00' NOT NULL,
    net decimal(17,5) DEFAULT '0.00' NOT NULL,
    total_gross decimal(17,5) DEFAULT '0.00' NOT NULL,
    total_net decimal(17,5) DEFAULT '0.00' NOT NULL,
    net_cart tinyint(4) unsigned DEFAULT '0' NOT NULL,

    tax int(11) unsigned DEFAULT '0' NOT NULL,
    total_tax int(11) unsigned DEFAULT '0' NOT NULL,
    tax_class int(11) unsigned DEFAULT '0' NOT NULL,
    products int(11) unsigned DEFAULT '0' NOT NULL,
    discounts int(11) unsigned DEFAULT '0' NOT NULL,
    shipping int(11) unsigned DEFAULT '0',
    shipments int(11) unsigned DEFAULT '0' NOT NULL,
    reversals int(11) unsigned DEFAULT '0' NOT NULL,
    refunds int(11) unsigned DEFAULT '0' NOT NULL,
    payment int(11) unsigned DEFAULT '0',

    comment text,

    additional text,
    additional_data text,

    INDEX `parent` (pid), INDEX `t3ver_oid` (t3ver_oid,t3ver_wsid),
);

#
# Table structure for table 'tx_cart_domain_model_order_address'
#
CREATE TABLE tx_cart_domain_model_order_address (
    record_type varchar(255) DEFAULT '' NOT NULL,

    item int(11) unsigned DEFAULT '0' NOT NULL,

    title varchar(255) DEFAULT '' NOT NULL,
    salutation varchar(255) DEFAULT '' NOT NULL,
    first_name varchar(255) DEFAULT '' NOT NULL,
    last_name varchar(255) DEFAULT '' NOT NULL,
    email varchar(255) DEFAULT '' NOT NULL,
    phone varchar(255) DEFAULT '' NOT NULL,
    fax varchar(255) DEFAULT '' NOT NULL,
    company varchar(255) DEFAULT '' NOT NULL,
    tax_identification_number varchar(255) DEFAULT '' NOT NULL,
    street varchar(255) DEFAULT '' NOT NULL,
    street_number varchar(255) DEFAULT '' NOT NULL,
    addition varchar(255) DEFAULT '' NOT NULL,
    zip varchar(255) DEFAULT '' NOT NULL,
    city varchar(255) DEFAULT '' NOT NULL,
    country varchar(255) DEFAULT '' NOT NULL,

    additional text,

    INDEX `parent` (pid), INDEX `t3ver_oid` (t3ver_oid,t3ver_wsid),
);

#
# Table structure for table 'tx_cart_domain_model_order_taxclass'
#
CREATE TABLE tx_cart_domain_model_order_taxclass (
    item int(11) unsigned DEFAULT '0' NOT NULL,

    title varchar(255) DEFAULT '' NOT NULL,
    value varchar(255) DEFAULT '' NOT NULL,
    calc decimal(17,5) DEFAULT '0.00' NOT NULL,

    INDEX `parent` (pid), INDEX `t3ver_oid` (t3ver_oid,t3ver_wsid),
);

#
# Table structure for table 'tx_cart_domain_model_order_tax'
#
CREATE TABLE tx_cart_domain_model_order_tax (
    item int(11) unsigned DEFAULT '0' NOT NULL,
    record_type varchar(255) DEFAULT '' NOT NULL,

    tax decimal(17,5) DEFAULT '0.00' NOT NULL,
    tax_class int(11) unsigned DEFAULT '0' NOT NULL,

    INDEX `parent` (pid), INDEX `t3ver_oid` (t3ver_oid,t3ver_wsid),
);

#
# Table structure for table 'tx_cart_domain_model_order_product'
#
CREATE TABLE tx_cart_domain_model_order_product (
    item int(11) unsigned DEFAULT '0' NOT NULL,

    product_id int(11) unsigned DEFAULT '0' NOT NULL,
    product_type varchar(255) DEFAULT '' NOT NULL,
    be_variant_identifier varchar(255) DEFAULT '' NOT NULL,

    sku varchar(255) DEFAULT '' NOT NULL,
    title varchar(255) DEFAULT '' NOT NULL,
    count int(11) DEFAULT '0' NOT NULL,
    price decimal(17,5) DEFAULT '0.00' NOT NULL,
    discount decimal(17,5) DEFAULT '0.00' NOT NULL,
    gross decimal(17,5) DEFAULT '0.00' NOT NULL,
    net decimal(17,5) DEFAULT '0.00' NOT NULL,
    tax decimal(17,5) DEFAULT '0.00' NOT NULL,
    tax_class int(11) unsigned DEFAULT '0' NOT NULL,

    additional text,
    additional_data text,

    product_additional int(11) unsigned DEFAULT '0' NOT NULL,

    shippable tinyint(4) unsigned DEFAULT '1' NOT NULL,
    cancelable tinyint(4) unsigned DEFAULT '1' NOT NULL,
    returnable tinyint(4) unsigned DEFAULT '1' NOT NULL,

    INDEX `parent` (pid), INDEX `t3ver_oid` (t3ver_oid,t3ver_wsid),
);

#
# Table structure for table 'tx_cart_domain_model_order_discount'
#
CREATE TABLE tx_cart_domain_model_order_discount (
    item int(11) unsigned DEFAULT '0' NOT NULL,

    title varchar(255) DEFAULT '' NOT NULL,
    code varchar(255) DEFAULT '' NOT NULL,
    gross decimal(17,5) DEFAULT '0.00' NOT NULL,
    net decimal(17,5) DEFAULT '0.00' NOT NULL,
    tax_class_id int(11) unsigned DEFAULT '1' NOT NULL,
    tax decimal(17,5) DEFAULT '0.00' NOT NULL,
    tax_class int(11) unsigned DEFAULT '0' NOT NULL,
    coupon_type varchar(255) DEFAULT '' NOT NULL,
    taxes text,

    INDEX `parent` (pid), INDEX `t3ver_oid` (t3ver_oid,t3ver_wsid),
);

#
# Table structure for table 'tx_cart_domain_model_order_productadditional'
#
CREATE TABLE tx_cart_domain_model_order_productadditional (
    product int(11) unsigned DEFAULT '0' NOT NULL,

    additional_type varchar(255) DEFAULT '' NOT NULL,
    additional_key varchar(255) DEFAULT '' NOT NULL,
    additional_value varchar(255) DEFAULT '' NOT NULL,

    additional text,
    additional_data text,

    INDEX `parent` (pid), INDEX `t3ver_oid` (t3ver_oid,t3ver_wsid),
);


#
# Table structure for table 'tx_cart_domain_model_order_shipping'
#
CREATE TABLE tx_cart_domain_model_order_shipping (
    item int(11) unsigned DEFAULT '0' NOT NULL,

    service_country varchar(255) DEFAULT '' NOT NULL,
    service_id int(11) DEFAULT '0' NOT NULL,
    name varchar(255) DEFAULT '' NOT NULL,
    status varchar(255) DEFAULT '0' NOT NULL,
    gross decimal(17,5) DEFAULT '0.00' NOT NULL,
    net decimal(17,5) DEFAULT '0.00' NOT NULL,
    tax decimal(17,5) DEFAULT '0.00' NOT NULL,
    tax_class int(11) unsigned DEFAULT '0' NOT NULL,

    note text,

    INDEX `parent` (pid), INDEX `t3ver_oid` (t3ver_oid,t3ver_wsid),
);

#
# Table structure for table 'tx_cart_domain_model_order_payment'
#
CREATE TABLE tx_cart_domain_model_order_payment (
    item int(11) unsigned DEFAULT '0' NOT NULL,

    service_country varchar(255) DEFAULT '' NOT NULL,
    service_id int(11) DEFAULT '0' NOT NULL,
    name varchar(255) DEFAULT '' NOT NULL,
    provider varchar(255) DEFAULT '' NOT NULL,
    status varchar(255) DEFAULT '0' NOT NULL,
    gross decimal(17,5) DEFAULT '0.00' NOT NULL,
    net decimal(17,5) DEFAULT '0.00' NOT NULL,
    tax decimal(17,5) DEFAULT '0.00' NOT NULL,
    tax_class int(11) unsigned DEFAULT '0' NOT NULL,

    note text,

    transactions int(11) unsigned DEFAULT '0' NOT NULL,

    INDEX `parent` (pid), INDEX `t3ver_oid` (t3ver_oid,t3ver_wsid),
);

#
# Table structure for table 'tx_cart_domain_model_order_transaction'
#
CREATE TABLE tx_cart_domain_model_order_transaction (
    payment int(11) unsigned DEFAULT '0' NOT NULL,

    provider varchar(20) DEFAULT ''  NOT NULL,
    txn_id varchar(255) DEFAULT ''  NOT NULL,
    txn_txt text,
    status varchar(255) DEFAULT 'unknown' NOT NULL,
    external_status_code varchar(255) DEFAULT '' NOT NULL,
    note text,

    INDEX `parent` (pid),
);

#
# Table structure for table 'tx_cart_domain_model_coupon'
#
CREATE TABLE tx_cart_domain_model_coupon (
    title varchar(255) DEFAULT '' NOT NULL,
    code varchar(255) DEFAULT '' NOT NULL,
    coupon_type varchar(255) DEFAULT 'cartdiscount' NOT NULL,
    discount decimal(17,5) DEFAULT '0.00' NOT NULL,
    tax_class_id int(11) unsigned DEFAULT '1' NOT NULL,
    cart_min_price decimal(17,5) DEFAULT '0.00' NOT NULL,
    is_combinable tinyint(4) unsigned DEFAULT '0' NOT NULL,
    is_relative_discount tinyint(4) unsigned DEFAULT '0' NOT NULL,
    handle_available tinyint(4) unsigned DEFAULT '0' NOT NULL,
    number_available int(11) DEFAULT '0' NOT NULL,
    number_used int(11) DEFAULT '0' NOT NULL,

    INDEX `parent` (pid), INDEX `t3ver_oid` (t3ver_oid,t3ver_wsid),
);

#
# Table structure for table 'tx_cart_domain_model_order_log'
#
CREATE TABLE tx_cart_domain_model_order_log (
    uid int(11) NOT NULL auto_increment,
    item int(11) DEFAULT '0' NOT NULL,
    type varchar(255) DEFAULT '' NOT NULL,

    request_id varchar(13) DEFAULT '' NOT NULL,
    crdate int(11) DEFAULT '0' NOT NULL,
    time_micro float DEFAULT '0' NOT NULL,
    log_level varchar(10) DEFAULT 'info' NOT NULL,
    level varchar(10) DEFAULT 'info' NOT NULL,
    message text,
    data text,

    arguments mediumtext,

    PRIMARY KEY (uid),
);

#
# Table structure for table 'tx_cart_domain_model_cart'
#
CREATE TABLE tx_cart_domain_model_cart (
    uid int(11) NOT NULL auto_increment,
    pid int(11) DEFAULT '0' NOT NULL,

    f_hash varchar(255) DEFAULT '' NOT NULL,
    s_hash varchar(255) DEFAULT '' NOT NULL,

    fe_user int(11) DEFAULT '0' NOT NULL,

    order_item int(11) unsigned DEFAULT '0' NOT NULL,

    serialized_cart text,

    was_ordered tinyint(4) unsigned DEFAULT '0' NOT NULL,

    INDEX `parent` (pid),
    PRIMARY KEY (uid)
);

#
# Table structure for table 'tx_cart_domain_model_tag'
#
CREATE TABLE tx_cart_domain_model_tag (
    title varchar(255) DEFAULT '' NOT NULL,

    KEY language (l10n_parent,sys_language_uid),

    INDEX `parent` (pid), INDEX `t3ver_oid` (t3ver_oid,t3ver_wsid),
);


#
# Table structure for table 'tx_cart_domain_model_order_change'
#
CREATE TABLE tx_cart_domain_model_order_change (
    uid int(11) NOT NULL auto_increment,
    item int(11) DEFAULT '0' NOT NULL,
    type varchar(255) DEFAULT '' NOT NULL,
    subject varchar(255) DEFAULT '' NOT NULL,
    old_value varchar(255) DEFAULT '' NOT NULL,
    new_value varchar(255) DEFAULT '' NOT NULL,
    data text,
    crdate int(11) DEFAULT '0' NOT NULL,
    be_user int(11) DEFAULT '0' NOT NULL,
    source varchar(30) DEFAULT '' NOT NULL,
    initiator varchar(255) DEFAULT '' NOT NULL,

    PRIMARY KEY (uid),
    KEY item (item,type),
);

#
# Table structure for table 'tx_cart_domain_model_order_shipment'
#
CREATE TABLE tx_cart_domain_model_order_shipment (
    item int(11) unsigned DEFAULT '0' NOT NULL,

    status varchar(255) DEFAULT '' NOT NULL,
    replacement tinyint(4) unsigned DEFAULT '0' NOT NULL,
    carrier varchar(255) DEFAULT '' NOT NULL,
    tracking_number varchar(255) DEFAULT '' NOT NULL,
    tracking_url varchar(2048) DEFAULT '' NOT NULL,
    shipped_date int(11) unsigned DEFAULT '0' NOT NULL,
    note text,

    products int(11) unsigned DEFAULT '0' NOT NULL,

    KEY item (item),
);

#
# Table structure for table 'tx_cart_domain_model_order_shipment_product'
#
CREATE TABLE tx_cart_domain_model_order_shipment_product (
    shipment int(11) unsigned DEFAULT '0' NOT NULL,
    order_product int(11) unsigned DEFAULT '0' NOT NULL,
    count int(11) unsigned DEFAULT '0' NOT NULL,

    KEY shipment (shipment),
    KEY order_product (order_product),
);

#
# Table structure for table 'tx_cart_domain_model_order_reversal'
#
CREATE TABLE tx_cart_domain_model_order_reversal (
    item int(11) unsigned DEFAULT '0' NOT NULL,

    type varchar(255) DEFAULT '' NOT NULL,
    status varchar(255) DEFAULT '' NOT NULL,
    reason text,
    return_number varchar(255) DEFAULT '' NOT NULL,
    received_date int(11) unsigned DEFAULT '0' NOT NULL,
    override_reason text,
    note text,

    products int(11) unsigned DEFAULT '0' NOT NULL,

    KEY item (item),
);

#
# Table structure for table 'tx_cart_domain_model_order_reversal_product'
#
CREATE TABLE tx_cart_domain_model_order_reversal_product (
    reversal int(11) unsigned DEFAULT '0' NOT NULL,
    order_product int(11) unsigned DEFAULT '0' NOT NULL,
    count int(11) unsigned DEFAULT '0' NOT NULL,
    restock tinyint(4) unsigned DEFAULT '0' NOT NULL,
    item_condition varchar(255) DEFAULT '' NOT NULL,

    KEY reversal (reversal),
    KEY order_product (order_product),
);

#
# Table structure for table 'tx_cart_domain_model_order_refund'
#
CREATE TABLE tx_cart_domain_model_order_refund (
    item int(11) unsigned DEFAULT '0' NOT NULL,
    reversal int(11) unsigned DEFAULT '0' NOT NULL,

    status varchar(255) DEFAULT '' NOT NULL,
    gross decimal(17,5) DEFAULT '0.00' NOT NULL,
    net decimal(17,5) DEFAULT '0.00' NOT NULL,
    transaction_id varchar(255) DEFAULT '' NOT NULL,
    credit_note_number varchar(255) DEFAULT '' NOT NULL,
    credit_note_date int(11) unsigned DEFAULT '0' NOT NULL,
    credit_note_pdfs int(11) unsigned DEFAULT '0',
    note text,
    override_reason text,

    refund_lines int(11) unsigned DEFAULT '0' NOT NULL,

    KEY item (item),
    KEY reversal (reversal),
);

#
# Table structure for table 'tx_cart_domain_model_order_refund_line'
#
CREATE TABLE tx_cart_domain_model_order_refund_line (
    refund int(11) unsigned DEFAULT '0' NOT NULL,
    type varchar(255) DEFAULT '' NOT NULL,
    order_product int(11) unsigned DEFAULT '0' NOT NULL,
    order_discount int(11) unsigned DEFAULT '0' NOT NULL,
    count int(11) unsigned DEFAULT '0' NOT NULL,
    title varchar(255) DEFAULT '' NOT NULL,
    gross decimal(17,5) DEFAULT '0.00' NOT NULL,
    net decimal(17,5) DEFAULT '0.00' NOT NULL,
    tax decimal(17,5) DEFAULT '0.00' NOT NULL,
    tax_class int(11) unsigned DEFAULT '0' NOT NULL,

    KEY refund (refund),
    KEY order_product (order_product),
);

#
# Table structure for table 'tx_cart_domain_model_parceloption'
#
CREATE TABLE tx_cart_domain_model_parceloption (
    title varchar(255) DEFAULT '' NOT NULL,
    carrier varchar(255) DEFAULT '' NOT NULL,
    product varchar(255) DEFAULT '' NOT NULL,
    services text,
    weight int(11) unsigned DEFAULT '0' NOT NULL,
    length int(11) unsigned DEFAULT '0' NOT NULL,
    width int(11) unsigned DEFAULT '0' NOT NULL,
    height int(11) unsigned DEFAULT '0' NOT NULL,
    tracking tinyint(4) unsigned DEFAULT '0' NOT NULL,
    coverage decimal(17,2) DEFAULT '0.00' NOT NULL,
    additional_insurance decimal(17,2) DEFAULT '0.00' NOT NULL,
    price decimal(17,2) DEFAULT '0.00' NOT NULL,
);

#
# Table structure for table 'tx_cart_domain_model_order_shippinglabel'
#
CREATE TABLE tx_cart_domain_model_order_shippinglabel (
    item int(11) unsigned DEFAULT '0' NOT NULL,
    shipment int(11) unsigned DEFAULT '0' NOT NULL,
    reversal int(11) unsigned DEFAULT '0' NOT NULL,

    type varchar(255) DEFAULT '' NOT NULL,
    status varchar(255) DEFAULT '' NOT NULL,
    carrier varchar(255) DEFAULT '' NOT NULL,
    parcel_option_title varchar(255) DEFAULT '' NOT NULL,
    tracking_number varchar(255) DEFAULT '' NOT NULL,
    carrier_reference varchar(255) DEFAULT '' NOT NULL,

    documents int(11) unsigned DEFAULT '0' NOT NULL,

    KEY item (item),
    KEY shipment (shipment),
    KEY reversal (reversal),
);

#
# Table structure for table 'tx_cart_domain_model_order_shippinglabel_document'
#
CREATE TABLE tx_cart_domain_model_order_shippinglabel_document (
    shipping_label int(11) unsigned DEFAULT '0' NOT NULL,

    type varchar(255) DEFAULT '' NOT NULL,
    media_type varchar(255) DEFAULT '' NOT NULL,
    title varchar(255) DEFAULT '' NOT NULL,
    content mediumblob,

    KEY shipping_label (shipping_label),
);
