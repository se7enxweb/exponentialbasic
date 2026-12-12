CREATE TABLE eZForm_Form (
  ID int NOT NULL DEFAULT 0,
  Name varchar(255) DEFAULT NULL,
  Receiver varchar(255) DEFAULT NULL,
  CC varchar(255) DEFAULT NULL,
  Sender varchar(255) DEFAULT NULL,
  SendAsUser varchar(1) DEFAULT NULL,
  CompletedPage varchar(255) DEFAULT NULL,
  InstructionPage varchar(255) DEFAULT NULL,
  Counter int DEFAULT NULL,
  PRIMARY KEY (ID)
);

CREATE TABLE eZForm_FormElement (
  ID int NOT NULL DEFAULT 0,
  Name varchar(255) DEFAULT NULL,
  Required int DEFAULT 0,
  ElementTypeID int DEFAULT NULL,
  Size int DEFAULT 0,
  Break int DEFAULT 0,
  PRIMARY KEY (ID)
);

CREATE TABLE eZForm_FormElementDict (
  ID int NOT NULL DEFAULT 0,
  Name varchar(255) DEFAULT NULL,
  FormID int DEFAULT NULL,
  ElementID int DEFAULT NULL,
  Placement int DEFAULT NULL,
  PRIMARY KEY (ID)
);

CREATE TABLE eZForm_FormElementFixedValueLink (
  ID int NOT NULL DEFAULT 0,
  ElementID int DEFAULT 0,
  FixedValueID int DEFAULT 0,
  PRIMARY KEY (ID)
);

CREATE TABLE eZForm_FormElementFixedValues (
  ID int NOT NULL DEFAULT 0,
  Value varchar(80) DEFAULT NULL,
  PRIMARY KEY (ID)
);

CREATE TABLE eZForm_FormElementType (
  ID int NOT NULL DEFAULT 0,
  Name varchar(255) DEFAULT NULL,
  Description text DEFAULT NULL,
  PRIMARY KEY (ID)
);

INSERT INTO eZForm_FormElementType VALUES (1,'text_field_item','HTML text field (input type="text")');
INSERT INTO eZForm_FormElementType VALUES (2,'text_area_item','HTML text area (textarea)');
INSERT INTO eZForm_FormElementType VALUES (3,'dropdown_item','HTML Select');
INSERT INTO eZForm_FormElementType VALUES (4,'multiple_select_item','HTML Multiple Select');
INSERT INTO eZForm_FormElementType VALUES (5,'checkbox_item','HTML CheckBox');
INSERT INTO eZForm_FormElementType VALUES (6,'radiobox_item','HTML RadioBox');

