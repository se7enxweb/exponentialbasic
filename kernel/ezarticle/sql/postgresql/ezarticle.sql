CREATE TABLE eZArticle_Article (
  ID int NOT NULL DEFAULT 0,
  Name varchar(100) DEFAULT NULL,
  Contents text DEFAULT NULL,
  ContentsWriterID int DEFAULT NULL,
  LinkText varchar(255) DEFAULT NULL,
  AuthorID int NOT NULL DEFAULT 0,
  Modified int NOT NULL DEFAULT 0,
  Created int NOT NULL DEFAULT 0,
  Published int NOT NULL DEFAULT 0,
  PageCount int DEFAULT NULL,
  IsPublished int DEFAULT 0,
  Keywords text DEFAULT NULL,
  Discuss int DEFAULT 0,
  TopicID int NOT NULL DEFAULT 0,
  StartDate int NOT NULL DEFAULT 0,
  StopDate int NOT NULL DEFAULT 0,
  ImportID varchar(255) DEFAULT NULL,
  PRIMARY KEY (ID)
);

CREATE TABLE eZArticle_ArticleCategoryDefinition (
  ID int NOT NULL DEFAULT 0,
  ArticleID int NOT NULL DEFAULT 0,
  CategoryID int NOT NULL DEFAULT 0,
  PRIMARY KEY (ID)
);


CREATE TABLE eZArticle_ArticleCategoryLink (
  ID int NOT NULL DEFAULT 0,
  ArticleID int NOT NULL DEFAULT 0,
  CategoryID int NOT NULL DEFAULT 0,
  Placement int NOT NULL DEFAULT 0,
  PRIMARY KEY (ID)
);

CREATE TABLE eZArticle_ArticleFileLink (
  ID int NOT NULL DEFAULT 0,
  ArticleID int NOT NULL DEFAULT 0,
  FileID int NOT NULL DEFAULT 0,
  Created int NOT NULL DEFAULT 0,
  PRIMARY KEY (ID)
);

CREATE TABLE eZArticle_ArticleFormDict (
  ID int NOT NULL DEFAULT 0,
  ArticleID int DEFAULT NULL,
  FormID int DEFAULT NULL,
  PRIMARY KEY (ID)
);

CREATE TABLE eZArticle_ArticleForumLink (
  ID int NOT NULL DEFAULT 0,
  ArticleID int NOT NULL DEFAULT 0,
  ForumID int NOT NULL DEFAULT 0,
  PRIMARY KEY (ID)
);

CREATE TABLE eZArticle_ArticleImageDefinition (
  ID int NOT NULL DEFAULT 0,
  ArticleID int NOT NULL DEFAULT 0,
  ThumbnailImageID int DEFAULT 0,
  ForumID int NOT NULL DEFAULT 0,
  PRIMARY KEY (ID)
);

CREATE TABLE eZArticle_ArticleImageLink (
  ID int NOT NULL DEFAULT 0,
  ArticleID int NOT NULL DEFAULT 0,
  ImageID int NOT NULL DEFAULT 0,
  Created int NOT NULL DEFAULT 0,
  Placement int NOT NULL DEFAULT 0,
  PRIMARY KEY (ID)
);

CREATE TABLE eZArticle_ArticleKeyword (
  ID int NOT NULL DEFAULT 0,
  ArticleID int NOT NULL DEFAULT 0,
  Keyword varchar(50) NOT NULL DEFAULT '',
  Automatic int NOT NULL DEFAULT 0,
  PRIMARY KEY (ID)
);

CREATE TABLE eZArticle_ArticlePermission (
  ID int NOT NULL DEFAULT 0,
  ObjectID int DEFAULT NULL,
  GroupID int DEFAULT NULL,
  ReadPermission int DEFAULT 0,
  WritePermission int DEFAULT 0,
  PRIMARY KEY (ID)
);

CREATE TABLE eZArticle_ArticleSectionDict (
  ID int NOT NULL DEFAULT 0,
  ArticleID int NOT NULL DEFAULT 0,
  ImageID int NOT NULL DEFAULT 0,
  Created int NOT NULL DEFAULT 0,
  Placement int NOT NULL DEFAULT 0,
  SectionID int NOT NULL DEFAULT 0,
  PRIMARY KEY (ID)
);

CREATE TABLE eZArticle_ArticleTypeLink (
 ID int NOT NULL DEFAULT 0,
  ArticleID int DEFAULT NULL,
  TypeID int DEFAULT NULL,
  PRIMARY KEY (ID)
);


CREATE TABLE eZArticle_Attribute (
  ID int NOT NULL DEFAULT 0,
  TypeID int DEFAULT NULL,
  Name char(150) DEFAULT NULL,
  Placement int DEFAULT NULL,
  Created int NOT NULL DEFAULT 0,
  PRIMARY KEY (ID)
);

CREATE TABLE eZArticle_AttributeValue (
  ID int NOT NULL DEFAULT 0,
  ArticleID int DEFAULT NULL,
  AttributeID int DEFAULT NULL,
  Value text DEFAULT NULL,
  PRIMARY KEY (ID)
);

CREATE TABLE eZArticle_BulkMailCategoryLink (
  ArticleCategoryID int NOT NULL DEFAULT 0,
  BulkMailCategoryID int NOT NULL DEFAULT 0,
  PRIMARY KEY (ArticleCategoryID,BulkMailCategoryID)
);

CREATE TABLE eZArticle_Category (
  ID int NOT NULL DEFAULT 0,
  Name varchar(100) DEFAULT NULL,
  Description text DEFAULT NULL,
  ParentID int DEFAULT 0,
  ExcludeFromSearch int DEFAULT 0,
  SortMode int NOT NULL DEFAULT 1,
  OwnerID int DEFAULT 0,
  Placement int DEFAULT 0,
  SectionID int NOT NULL DEFAULT 0,
  ImageID int DEFAULT NULL,
  EditorGroupID int DEFAULT 0,
  ListLimit int DEFAULT 0,
  PRIMARY KEY (ID)
);

CREATE TABLE eZArticle_CategoryPermission (
  ID int NOT NULL DEFAULT 0,
  ObjectID int DEFAULT NULL,
  GroupID int DEFAULT NULL,
  ReadPermission int DEFAULT 0,
  WritePermission int DEFAULT 0,
  PRIMARY KEY (ID)
);

CREATE TABLE eZArticle_CategoryReaderLink (
  ID int NOT NULL DEFAULT 0,
  CategoryID int NOT NULL DEFAULT 0,
  GroupID int NOT NULL DEFAULT 0,
  Created int NOT NULL DEFAULT 0,
  PRIMARY KEY (ID)
);

CREATE TABLE eZArticle_Link (
  ID int NOT NULL DEFAULT 0,
  SectionID int NOT NULL DEFAULT 0,
  Name varchar(60) DEFAULT NULL,
  URL text DEFAULT NULL,
  Placement int NOT NULL DEFAULT 0,
  ModuleType int NOT NULL DEFAULT 0,
  PRIMARY KEY (ID)
);

CREATE TABLE eZArticle_LinkSection (
  ID int NOT NULL DEFAULT 0,
  Name varchar(30) DEFAULT NULL,
  PRIMARY KEY (ID)
);

CREATE TABLE eZArticle_Log (
  ID int NOT NULL DEFAULT 0,
  ArticleID int NOT NULL DEFAULT 0,
  Created int NOT NULL DEFAULT 0,
  Message text NOT NULL DEFAULT '',
  UserID int NOT NULL DEFAULT 0,
  PRIMARY KEY (ID)
);

CREATE TABLE eZArticle_Topic (
  ID int NOT NULL DEFAULT 0,
  Name varchar(255) DEFAULT NULL,
  Description text DEFAULT NULL,
  Created int NOT NULL DEFAULT 0,
  PRIMARY KEY (ID)
);

CREATE TABLE eZArticle_Type (
  ID int NOT NULL DEFAULT 0,
  Name varchar(150) DEFAULT NULL,
  PRIMARY KEY (ID)
);

CREATE TABLE eZArticle_Word (
  ID int NOT NULL DEFAULT 0,
  Frequency float DEFAULT 0.2,
  Word varchar(50) NOT NULL DEFAULT '',
  UNIQUE (ID)
);

CREATE TABLE eZArticle_ArticleMediaLink (
  ID int NOT NULL DEFAULT 0,
  ArticleID int NOT NULL DEFAULT 0,
  MediaID int NOT NULL DEFAULT 0,
  Created int DEFAULT NULL,
  PRIMARY KEY (ID)
);

CREATE TABLE eZArticle_ArticleWordLink (
  ArticleID int NOT NULL DEFAULT 0,
  Frequency float DEFAULT 0.2,
  WordID int NOT NULL DEFAULT 0
);

CREATE TABLE eZArticle_ArticleKeywordFirstLetter (
  ID int NOT NULL DEFAULT 0,
  Letter char(1) NOT NULL DEFAULT ''
);


CREATE INDEX Article_Name ON eZArticle_Article (Name);
CREATE INDEX Article_Published ON eZArticle_Article (Published);
-- CREATE FULLTEXT INDEX Article_Fulltext ON eZArticle_Article (Contents);
-- CREATE FULLTEXT INDEX Article_FulltextName ON eZArticle_Article (Name);

CREATE INDEX Link_ArticleID ON eZArticle_ArticleCategoryLink (ArticleID);
CREATE INDEX Link_CategoryID ON eZArticle_ArticleCategoryLink (CategoryID);
CREATE INDEX Link_Placement ON eZArticle_ArticleCategoryLink (Placement);

CREATE INDEX WordLink_ArticleID ON eZArticle_ArticleWordLink (ArticleID);
CREATE INDEX WordLink_WordID ON eZArticle_ArticleWordLink (WordID);
CREATE INDEX Word_Word ON eZArticle_Word (Word);
CREATE UNIQUE INDEX Word_ID ON eZArticle_Word (ID);
CREATE UNIQUE INDEX ArticleID ON eZArticle_ArticleImageDefinition (ArticleID);

CREATE INDEX ArticlePermission_ObjectID ON eZArticle_ArticlePermission (ObjectID);
CREATE INDEX ArticlePermission_GroupID ON eZArticle_ArticlePermission (GroupID);
CREATE INDEX ArticlePermission_WritePermission ON eZArticle_ArticlePermission (WritePermission);
CREATE INDEX ArticlePermission_ReadPermission ON eZArticle_ArticlePermission (ReadPermission);

CREATE INDEX Def_ArticleID ON eZArticle_ArticleCategoryDefinition (ArticleID);
CREATE INDEX Def_CategoryID ON eZArticle_ArticleCategoryDefinition (CategoryID);

CREATE INDEX ArticleKeyword_Keyword ON eZArticle_ArticleKeyword (Keyword);
CREATE INDEX ArticleKeyword_ArticleID ON eZArticle_ArticleKeyword (ArticleID);

CREATE INDEX ArticleAttribute_Placement ON eZArticle_Attribute (Placement);
CREATE INDEX ArticleAttributeValue_ArticleID ON eZArticle_AttributeValue (ArticleID, AttributeID);
