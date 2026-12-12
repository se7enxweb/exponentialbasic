CREATE TABLE eZTrade_AlternativeCurrency (
  ID int NOT NULL DEFAULT 0,
  TypeID int DEFAULT NULL,
  Name varchar(150) DEFAULT NULL,
  Created int NOT NULL DEFAULT 0,
  Placement int DEFAULT 0,
  AttributeType int DEFAULT 1,
  Unit varchar(8) DEFAULT NULL,
  PRIMARY KEY (ID)
);

CREATE TABLE eZTrade_Attribute (
  ID int NOT NULL,
  TypeID int default NULL,
  Name varchar(150) default NULL,
  Created int NOT NULL,
  Placement int default '0',
  AttributeType int default '1',
  Unit varchar(8) default NULL,
  PRIMARY KEY (ID)
);

CREATE TABLE eZTrade_AttributeValue (
  ID int NOT NULL DEFAULT 0,
  ProductID int DEFAULT NULL,
  AttributeID int DEFAULT NULL,
  Value varchar(200) DEFAULT NULL,
  PRIMARY KEY (ID)
);

CREATE TABLE eZTrade_BoxType (
  ID int NOT NULL DEFAULT 0,
  Name varchar(100) DEFAULT NULL,
  Length int NOT NULL DEFAULT 0,
  Height int NOT NULL DEFAULT 0,
  Width int NOT NULL DEFAULT 0,
  PRIMARY KEY (ID)
);

CREATE TABLE eZTrade_Cart (
  ID int NOT NULL DEFAULT 0,
  SessionID int DEFAULT NULL,
  CompanyID int DEFAULT 0,
  PersonID int DEFAULT 0,
  PRIMARY KEY (ID)
);

CREATE TABLE eZTrade_CartItem (
  ID int NOT NULL DEFAULT 0,
  ProductID int DEFAULT NULL,
  Count int DEFAULT NULL,
  CartID int DEFAULT NULL,
  WishListItemID int NOT NULL DEFAULT 0,
  VoucherInformationID int NOT NULL DEFAULT 0,
  OptionParentID int NOT NULL DEFAULT 0,
  OptionRequired smallint NOT NULL DEFAULT 0,
  PRIMARY KEY (ID)
);

CREATE TABLE eZTrade_CartOptionValue (
  ID int NOT NULL DEFAULT 0,
  CartItemID int DEFAULT NULL,
  OptionID int DEFAULT NULL,
  OptionValueID int DEFAULT NULL,
  RemoteID varchar(100) DEFAULT NULL,
  Count int DEFAULT NULL,
  PRIMARY KEY (ID)
);

CREATE TABLE eZTrade_CartShipOptions (
  ID int NOT NULL DEFAULT 0,
  AddressID int DEFAULT NULL,
  ServiceCode varchar(250) DEFAULT NULL,
  CartID int DEFAULT NULL,
  PRIMARY KEY (ID)
);

CREATE TABLE eZTrade_Category (
  ID int NOT NULL DEFAULT 0,
  Parent int DEFAULT NULL,
  Description text DEFAULT NULL,
  Name varchar(100) DEFAULT NULL,
  ImageID int DEFAULT NULL,
  SortMode int NOT NULL DEFAULT 1,
  RemoteID varchar(100) DEFAULT NULL,
  SectionID int NOT NULL DEFAULT 1,
  PRIMARY KEY (ID)
);

CREATE TABLE eZTrade_CategoryOptionLink (
  ID int NOT NULL DEFAULT 0,
  CategoryID int DEFAULT NULL,
  OptionID int DEFAULT NULL,
  PRIMARY KEY (ID)
);

CREATE TABLE eZTrade_CategoryPermission (
  ID int NOT NULL DEFAULT 0,
  ObjectID int DEFAULT NULL,
  GroupID int DEFAULT NULL,
  ReadPermission int DEFAULT 0,
  WritePermission int DEFAULT 0,
  PRIMARY KEY (ID)
);

CREATE TABLE eZTrade_GroupPriceLink (
  GroupID int NOT NULL DEFAULT 0,
  PriceID int NOT NULL DEFAULT 0,
  PRIMARY KEY (GroupID,PriceID)
);

CREATE TABLE eZTrade_Link (
  ID int NOT NULL DEFAULT 0,
  SectionID int NOT NULL DEFAULT 0,
  Name varchar(60) DEFAULT NULL,
  URL text DEFAULT NULL,
  Placement int NOT NULL DEFAULT 0,
  ModuleType int NOT NULL DEFAULT 0,
  PRIMARY KEY (ID)
);

CREATE TABLE eZTrade_LinkSection (
  ID int NOT NULL DEFAULT 0,
  Name varchar(30) DEFAULT NULL,
  PRIMARY KEY (ID)
);

CREATE TABLE eZTrade_Option (
  ID int NOT NULL DEFAULT 0,
  Name varchar(100) DEFAULT NULL,
  Description text DEFAULT NULL,
  Comment text NOT NULL DEFAULT '',
  RemoteID varchar(100) DEFAULT NULL,
  PRIMARY KEY (ID)
);

CREATE TABLE eZTrade_OptionValue (
  ID int NOT NULL,
  OptionID int DEFAULT NULL,
  Placement int NOT NULL DEFAULT 1,
  Price numeric(10,2) DEFAULT NULL,
  RemoteID varchar(100) NOT NULL DEFAULT '',
  ProductID int DEFAULT NULL,
  PRIMARY KEY (ID)
);

CREATE TABLE eZTrade_OptionValueContent (
  ID int NOT NULL DEFAULT 0,
  Value varchar(30) DEFAULT NULL,
  ValueID int NOT NULL DEFAULT 0,
  Placement int NOT NULL DEFAULT 1,
  IsProduct smallint NOT NULL DEFAULT 0,
  ProductNumber varchar(255) DEFAULT NULL,
  PRIMARY KEY (ID)
);

CREATE TABLE eZTrade_OptionValueHeader (
  ID int NOT NULL DEFAULT 0,
  Name varchar(30) DEFAULT NULL,
  OptionID int NOT NULL DEFAULT 0,
  Placement int NOT NULL DEFAULT 1,
  PRIMARY KEY (ID)
);

CREATE TABLE eZTrade_Order (
  ID int NOT NULL DEFAULT 0,
  UserID int NOT NULL DEFAULT 0,
  ShippingCharge numeric(10,2) DEFAULT NULL,
  PaymentMethod text DEFAULT NULL,
  ShippingAddressID int DEFAULT NULL,
  BillingAddressID int DEFAULT NULL,
  IsExported int NOT NULL DEFAULT 0,
  Date int DEFAULT NULL,
  ShippingVAT float NOT NULL DEFAULT 0,
  ShippingTypeID varchar(255) NOT NULL DEFAULT '0',
  IsVATInc int DEFAULT 0,
  CompanyID int DEFAULT 0,
  PersonID int DEFAULT 0,
  Comment text DEFAULT NULL,
  PRIMARY KEY (ID)
);

CREATE TABLE eZTrade_OrderItem (
  ID int NOT NULL DEFAULT 0,
  OrderID int NOT NULL DEFAULT 0,
  Count int DEFAULT NULL,
  Price numeric(10,2) DEFAULT NULL,
  ProductID int DEFAULT NULL,
  VAT numeric(10,2) DEFAULT NULL,
  ExpiryDate int DEFAULT NULL,
  PRIMARY KEY (ID)
);

CREATE TABLE eZTrade_OrderOptionValue (
  ID int NOT NULL DEFAULT 0,
  OrderItemID int DEFAULT NULL,
  OptionName text DEFAULT NULL,
  ValueName text DEFAULT NULL,
  RemoteID varchar(100) DEFAULT '',
  PRIMARY KEY (ID)
);

CREATE TABLE eZTrade_OrderPayment (
  ID int NOT NULL DEFAULT 0,
  OrderID int NOT NULL DEFAULT 0,
  CardNumber text NOT NULL DEFAULT '',
  CardExpiration text NOT NULL DEFAULT '',
  CardAuthorization varchar(25) DEFAULT NULL,
  CardTransID varchar(25) DEFAULT NULL,
  CardCVV2 char(1) DEFAULT NULL,
  CardAVS char(3) DEFAULT NULL,
  PRIMARY KEY (ID)
);

CREATE TABLE eZTrade_OrderStatus (
  ID int NOT NULL DEFAULT 0,
  StatusID int NOT NULL DEFAULT 0,
  Altered int NOT NULL DEFAULT 0,
  AdminID int DEFAULT NULL,
  OrderID int NOT NULL DEFAULT 0,
  Comment text DEFAULT NULL,
  PRIMARY KEY (ID)
);

CREATE TABLE eZTrade_OrderStatusType (
  ID int NOT NULL DEFAULT 0,
  Name varchar(25) NOT NULL DEFAULT '',
  PRIMARY KEY (ID),
  UNIQUE (Name)
);

INSERT INTO eZTrade_OrderStatusType VALUES (1,'intl-initial');
INSERT INTO eZTrade_OrderStatusType VALUES (2,'intl-sent');
INSERT INTO eZTrade_OrderStatusType VALUES (3,'intl-paid');
INSERT INTO eZTrade_OrderStatusType VALUES (4,'intl-undefined');

CREATE TABLE eZTrade_PreOrder (
  ID int NOT NULL DEFAULT 0,
  Created int NOT NULL DEFAULT 0,
  OrderID int NOT NULL DEFAULT 0,
  PRIMARY KEY (ID)
);

CREATE TABLE eZTrade_PriceGroup (
  ID int NOT NULL DEFAULT 0,
  Name varchar(50) DEFAULT NULL,
  Description text DEFAULT NULL,
  Placement int NOT NULL DEFAULT 1,
  PRIMARY KEY (ID)
);

CREATE TABLE eZTrade_Product (
  ID int NOT NULL DEFAULT 0,
  Name varchar(100) DEFAULT NULL,
  Contents text DEFAULT NULL,
  Brief text DEFAULT NULL,
  Description text DEFAULT NULL,
  Keywords varchar(100) DEFAULT NULL,
  Price numeric(10,5) DEFAULT NULL,
  ListPrice numeric(10,2) DEFAULT NULL,
  ShowPrice int DEFAULT 1,
  ShowProduct int DEFAULT 1,
  Discontinued int DEFAULT 0,
  ProductNumber varchar(100) DEFAULT NULL,
  ExternalLink varchar(200) DEFAULT NULL,
  IsHotDeal int DEFAULT 0,
  Weight int NOT NULL DEFAULT 0,
  RemoteID varchar(100) DEFAULT NULL,
  VATTypeID int NOT NULL DEFAULT 0,
  BoxTypeID int NOT NULL DEFAULT 0,
  ShippingGroupID int NOT NULL DEFAULT 0,
  ProductType int DEFAULT 1,
  ExpiryTime int NOT NULL DEFAULT 0,
  StockDate int DEFAULT NULL,
  Published int DEFAULT NULL,
  IncludesVAT int DEFAULT 1,
  FlatUPS varchar(9) NOT NULL DEFAULT 'off',
  FlatUSPS varchar(9) NOT NULL DEFAULT 'off',
  FlatCombine smallint NOT NULL DEFAULT 0,
  CatalogNumber varchar(255) DEFAULT NULL,
  PRIMARY KEY (ID)
);

CREATE TABLE eZTrade_ProductCategoryDefinition (
  ID int NOT NULL DEFAULT 0,
  ProductID int NOT NULL DEFAULT 0,
  CategoryID int NOT NULL DEFAULT 0,
  PRIMARY KEY (ID)
);

CREATE TABLE eZTrade_ProductCategoryLink (
  ID int NOT NULL DEFAULT 0,
  CategoryID int DEFAULT NULL,
  ProductID int DEFAULT NULL,
  Placement int NOT NULL DEFAULT 0,
  PRIMARY KEY (ID)
);

CREATE TABLE eZTrade_ProductFileLink (
  ID int NOT NULL DEFAULT 0,
  ProductID int NOT NULL DEFAULT 0,
  FileID int NOT NULL DEFAULT 0,
  Created int NOT NULL DEFAULT 0,
  PRIMARY KEY (ID)
);

CREATE TABLE eZTrade_ProductFormDict (
  ID int NOT NULL DEFAULT 0,
  ProductID int DEFAULT NULL,
  FormID int DEFAULT NULL,
  PRIMARY KEY (ID)
);

CREATE TABLE eZTrade_ProductForumLink (
  ID int NOT NULL DEFAULT 0,
  ProductID int NOT NULL DEFAULT 0,
  ForumID int NOT NULL DEFAULT 0,
  PRIMARY KEY (ID)
);

CREATE TABLE eZTrade_ProductImageDefinition (
  ProductID int NOT NULL DEFAULT 0,
  ThumbnailImageID int DEFAULT NULL,
  MainImageID int DEFAULT NULL,
  PRIMARY KEY (ProductID)
);

CREATE TABLE eZTrade_ProductImageLink (
  ID int NOT NULL DEFAULT 0,
  ProductID int DEFAULT NULL,
  Placement int DEFAULT 0,
  ImageID int DEFAULT NULL,
  Created int NOT NULL DEFAULT 0,
  PRIMARY KEY (ID)
);

CREATE TABLE eZTrade_ProductOptionLink (
  ID int NOT NULL DEFAULT 0,
  ProductID int DEFAULT NULL,
  OptionID int DEFAULT NULL,
  PRIMARY KEY (ID)
);

CREATE TABLE eZTrade_ProductPermission (
  ID int NOT NULL,
  ObjectID int default NULL,
  GroupID int default NULL,
  ReadPermission int default '0',
  WritePermission int default '0',
  PRIMARY KEY (ID)
);

CREATE TABLE eZTrade_ProductPermissionLink (
  ID int NOT NULL DEFAULT 0,
  ProductID int NOT NULL DEFAULT 0,
  GroupID int NOT NULL DEFAULT 0,
  PRIMARY KEY (ID)
);

CREATE TABLE eZTrade_ProductPriceLink (
  ProductID int NOT NULL DEFAULT 0,
  PriceID int NOT NULL DEFAULT 0,
  OptionID int NOT NULL DEFAULT 0,
  ValueID int NOT NULL DEFAULT 0,
  Price numeric(10,2) DEFAULT NULL,
  PRIMARY KEY (ProductID,PriceID,OptionID,ValueID)
);

CREATE TABLE eZTrade_ProductPriceRange (
  ID int NOT NULL DEFAULT 0,
  Min int DEFAULT 0,
  Max int DEFAULT 0,
  ProductID int DEFAULT 0,
  PRIMARY KEY (ID)
);

CREATE TABLE eZTrade_ProductQuantityDict (
  ProductID int NOT NULL DEFAULT 0,
  QuantityID int NOT NULL DEFAULT 0,
  PRIMARY KEY (ProductID,QuantityID)
);

CREATE TABLE eZTrade_ProductSectionDict (
  ID int NOT NULL DEFAULT 0,
  ProductID int NOT NULL DEFAULT 0,
  SectionID int NOT NULL DEFAULT 0,
  Placement int NOT NULL DEFAULT 0,
  PRIMARY KEY (ProductID,SectionID)
);

CREATE TABLE eZTrade_ProductTypeLink (
  ID int NOT NULL DEFAULT 0,
  ProductID int DEFAULT NULL,
  TypeID int DEFAULT NULL,
  PRIMARY KEY (ID)
);

CREATE TABLE eZTrade_Quantity (
  ID int NOT NULL DEFAULT 0,
  Quantity int NOT NULL DEFAULT 0,
  PRIMARY KEY (ID)
);

CREATE TABLE eZTrade_QuantityRange (
  ID int NOT NULL DEFAULT 0,
  MaxRange int DEFAULT NULL,
  Name varchar(30) DEFAULT NULL,
  PRIMARY KEY (ID)
);

CREATE TABLE eZTrade_ShippingGroup (
  ID int NOT NULL DEFAULT 0,
  Name varchar(100) DEFAULT NULL,
  Created int NOT NULL DEFAULT 0,
  PRIMARY KEY (ID)
);

CREATE TABLE eZTrade_ShippingType (
  ID int NOT NULL DEFAULT 0,
  Name varchar(100) DEFAULT NULL,
  Created int NOT NULL DEFAULT 0,
  IsDefault int NOT NULL DEFAULT 0,
  VATTypeID int NOT NULL DEFAULT 0,
  PRIMARY KEY (ID)
);

CREATE TABLE eZTrade_ShippingValue (
  ID int NOT NULL DEFAULT 0,
  ShippingGroupID int NOT NULL DEFAULT 0,
  ShippingTypeID int NOT NULL DEFAULT 0,
  StartValue float NOT NULL DEFAULT 0,
  AddValue float NOT NULL DEFAULT 0,
  PRIMARY KEY (ID)
);

CREATE TABLE eZTrade_Type (
  ID int NOT NULL DEFAULT 0,
  Name varchar(150) DEFAULT NULL,
  Description text DEFAULT NULL,
  PRIMARY KEY (ID)
);

CREATE TABLE eZTrade_VATType (
  ID int NOT NULL DEFAULT 0,
  Name varchar(100) DEFAULT NULL,
  VATValue float NOT NULL DEFAULT 0,
  Created int NOT NULL DEFAULT 0,
  PRIMARY KEY (ID)
);

CREATE TABLE eZTrade_ValueQuantityDict (
  ValueID int NOT NULL DEFAULT 0,
  QuantityID int NOT NULL DEFAULT 0,
  PRIMARY KEY (ValueID,QuantityID)
);

CREATE TABLE eZTrade_Voucher (
  ID int NOT NULL DEFAULT 0,
  Created int DEFAULT 0,
  Price float DEFAULT 0,
  Available int DEFAULT 0,
  KeyNumber varchar(50) DEFAULT NULL,
  MailMethod int DEFAULT 1,
  UserID int DEFAULT 0,
  ProductID int DEFAULT 0,
  VoucherID int DEFAULT 0,
  TotalValue int DEFAULT 0,
  PRIMARY KEY (ID)
);

CREATE TABLE eZTrade_VoucherInformation (
  ID int NOT NULL DEFAULT 0,
  VoucherID int DEFAULT 0,
  OnlineID int DEFAULT 0,
  ToAddressID int DEFAULT 0,
  Description text DEFAULT NULL,
  PreOrderID int DEFAULT 0,
  Price int DEFAULT 0,
  MailMethod int DEFAULT 1,
  ToName varchar(80) DEFAULT NULL,
  FromName varchar(80) DEFAULT NULL,
  FromOnlineID int DEFAULT 0,
  FromAddressID int DEFAULT 0,
  ProductID int DEFAULT 0,
  PRIMARY KEY (ID)
);

CREATE TABLE eZTrade_VoucherUsed (
  ID int NOT NULL DEFAULT 0,
  Used int DEFAULT 0,
  Price float DEFAULT NULL,
  VoucherID int DEFAULT 0,
  OrderID int DEFAULT 0,
  UserID int DEFAULT 0,
  PRIMARY KEY (ID)
);

CREATE TABLE eZTrade_WishList (
  ID int NOT NULL,
  UserID int DEFAULT NULL,
  IsPublic int NOT NULL DEFAULT 0,
  PRIMARY KEY (ID)
);

CREATE TABLE eZTrade_WishListItem (
  ID int NOT NULL DEFAULT 0,
  ProductID int DEFAULT NULL,
  Count int DEFAULT NULL,
  WishListID int DEFAULT NULL,
  IsBought int NOT NULL DEFAULT 0,
  PRIMARY KEY (ID)
);

CREATE TABLE eZTrade_WishListOptionValue (
  ID int NOT NULL DEFAULT 0,
  WishListItemID int DEFAULT NULL,
  OptionID int DEFAULT NULL,
  OptionValueID int DEFAULT NULL,
  PRIMARY KEY (ID)
);

CREATE INDEX TradeCategory_Name ON eZTrade_Category (Name);
CREATE INDEX TradeCategory_Parent ON eZTrade_Category (Parent);
CREATE INDEX TradeProduct_Name ON eZTrade_Product (Name);
CREATE INDEX TradeProduct_Keywords ON eZTrade_Product (Keywords);
CREATE INDEX TradeProduct_Price ON eZTrade_Product (Price);
CREATE INDEX TradeProductLink_CategoryID ON eZTrade_ProductCategoryLink (CategoryID);
CREATE INDEX TradeProductLink_ProductID ON eZTrade_ProductCategoryLink (ProductID);
CREATE INDEX TradeProductOption_ProductID ON eZTrade_ProductOptionLink (ProductID);
CREATE INDEX TradeProductOption_OptionID ON eZTrade_ProductOptionLink (OptionID);
CREATE INDEX TradeProductOption_OptionValueContent ON  eZTrade_OptionValueContent  (ValueID);
CREATE INDEX Trade_CartSessionID ON  eZTrade_Cart  (SessionID);
CREATE INDEX TradeProductDef_ProductID ON eZTrade_ProductCategoryDefinition (ProductID);

CREATE INDEX TradeAttributeValue_ProductID ON eZTrade_AttributeValue (ProductID);
CREATE INDEX TradeAttributeValue_AttributeID ON eZTrade_AttributeValue (AttributeID);

CREATE INDEX TradeCart_Session ON eZTrade_Cart (SessionID);

CREATE INDEX TradeCartOptionValue_CartItemID ON eZTrade_CartOptionValue (CartItemID);


