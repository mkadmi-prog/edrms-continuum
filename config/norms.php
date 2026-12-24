<?php

return array (
  'org_units' => 
  array (
    'ref' => 'MoReq2010 · User and group service',
    'en' => 'Records keep the identity of the unit that created them. A dissolved unit is not deleted: it remains the producer of its records (ISO 23081-1, agent entity).',
    'fr' => 'Les records gardent l\'identité du service qui les a produits. Un service dissous n\'est pas supprimé : il reste le producteur de ses records (ISO 23081-1, entité agent).',
    'ar' => 'تحتفظ الوثائق بهوية الوحدة التي أنشأتها. لا تُحذف الوحدة المحلولة، بل تبقى منتجة لوثائقها (ISO 23081-1، كيان الفاعل).',
  ),
  'users' => 
  array (
    'ref' => 'MoReq2010 · Model role service',
    'en' => 'Each person acts through roles. Permissions belong to roles, not to individuals, so that responsibilities are explicit and auditable.',
    'fr' => 'Chaque personne agit à travers des rôles. Les droits appartiennent aux rôles et non aux individus : les responsabilités sont explicites et vérifiables.',
    'ar' => 'يعمل كل شخص من خلال أدوار. الصلاحيات مرتبطة بالأدوار لا بالأفراد، حتى تكون المسؤوليات واضحة وقابلة للتدقيق.',
  ),
  'clearance' => 
  array (
    'ref' => 'ISO/IEC 27001:2022 · A.5.15 Access control',
    'en' => 'A user sees a document only if its confidentiality level does not exceed his or her clearance. Hidden documents do not even appear in lists.',
    'fr' => 'Un utilisateur ne voit un document que si son niveau de confidentialité ne dépasse pas son habilitation. Les documents cachés n\'apparaissent même pas dans les listes.',
    'ar' => 'لا يرى المستخدم المستند إلا إذا كانت درجة سريته لا تتجاوز مستوى تصريحه. والمستندات المحجوبة لا تظهر حتى في القوائم.',
  ),
  'classification' => 
  array (
    'ref' => 'ISO 15489-1:2016 · 8.3 & 9.4 · MoReq2010 Classification service',
    'en' => 'The classification scheme is built from business functions, then activities, then transactions. Every record is linked to the activity that produced it, which gives it context and later drives its retention.',
    'fr' => 'Le plan de classification part des fonctions, puis des activités, puis des transactions. Chaque record est lié à l\'activité qui l\'a produit : cela lui donne son contexte et détermine plus tard sa conservation.',
    'ar' => 'يُبنى نظام التصنيف انطلاقًا من وظائف المؤسسة ثم أنشطتها ثم معاملاتها. ترتبط كل وثيقة بالنشاط الذي أنتجها، فيمنحها ذلك سياقها ويحدد لاحقًا مدة استبقائها.',
  ),
  'classification_close' => 
  array (
    'ref' => 'ISO 15489-1:2016 · 8.3',
    'en' => 'A heading of the scheme is closed, never deleted, because records already classified under it must keep their original context.',
    'fr' => 'Une rubrique du plan est fermée, jamais supprimée, car les records déjà classés dessous doivent garder leur contexte d\'origine.',
    'ar' => 'يُغلق بند التصنيف ولا يُحذف أبدًا، لأن الوثائق المصنفة تحته يجب أن تحتفظ بسياقها الأصلي.',
  ),
  'folders' => 
  array (
    'ref' => 'MoReq2010 · Aggregations',
    'en' => 'A folder (file) groups the records of one matter. It is opened, then closed; a closed folder accepts no new record. Its closing date starts the retention period.',
    'fr' => 'Un dossier regroupe les records d\'une même affaire. Il est ouvert puis clos ; un dossier clos n\'accepte plus de record. Sa date de clôture fait courir le délai de conservation.',
    'ar' => 'يجمع الملف وثائق موضوع واحد. يُفتح ثم يُغلق، ولا يقبل الملف المغلق أي وثيقة جديدة. ويبدأ من تاريخ إغلاقه حساب مدة الاستبقاء.',
  ),
  'capture' => 
  array (
    'ref' => 'ISO 15489-1:2016 · 9.3 Capturing records',
    'en' => 'Capture gives the document a unique identifier, links it to its context (folder, classification, unit) and records its metadata and a SHA-256 fixity value.',
    'fr' => 'La capture donne au document un identifiant unique, le relie à son contexte (dossier, classification, service) et enregistre ses métadonnées et une empreinte SHA-256.',
    'ar' => 'يمنح الالتقاطُ المستندَ معرّفًا فريدًا، ويربطه بسياقه (الملف والتصنيف والوحدة)، ويسجّل بياناته الوصفية وبصمته SHA-256.',
  ),
  'metadata' => 
  array (
    'ref' => 'ISO 23081-1:2017',
    'en' => 'Metadata describe the record, the agent who acted, the activity and the relations between them. Each document type defines the metadata that are mandatory.',
    'fr' => 'Les métadonnées décrivent le record, l\'agent qui a agi, l\'activité et leurs relations. Chaque type documentaire définit ses métadonnées obligatoires.',
    'ar' => 'تصف البيانات الوصفية الوثيقة والفاعل والنشاط والعلاقات بينها. ويحدد كل نوع من المستندات البيانات الإلزامية.',
  ),
  'declare' => 
  array (
    'ref' => 'ISO 15489-1:2016 · 5.2.2 · MoReq2010 Record service',
    'en' => 'Declaring a document as a record fixes it: content and core metadata can no longer be changed and the record cannot be deleted outside an authorised disposition. This protects authenticity, reliability, integrity and usability.',
    'fr' => 'Déclarer un document comme record le fige : son contenu et ses métadonnées essentielles ne peuvent plus changer, et il ne peut être supprimé qu\'au terme d\'un sort final autorisé. Cela protège l\'authenticité, la fiabilité, l\'intégrité et l\'exploitabilité.',
    'ar' => 'اعتماد المستند وثيقةً يثبّته: لا يمكن بعد ذلك تغيير محتواه ولا بياناته الوصفية الأساسية، ولا حذفه خارج إجراء نهائي معتمد. وبذلك تُصان أصالته وموثوقيته وسلامته وقابليته للاستخدام.',
  ),
  'record_locked' => 
  array (
    'ref' => 'ISO 15489-1:2016 · 5.2.2',
    'en' => 'This action is refused because the item is a declared record. A record may only be destroyed through an approved disposition, never deleted by a user.',
    'fr' => 'Cette action est refusée car l\'élément est un record déclaré. Un record ne peut être détruit que par un sort final approuvé, jamais supprimé par un utilisateur.',
    'ar' => 'رُفض هذا الإجراء لأن العنصر وثيقة معتمدة. لا يمكن إتلاف الوثيقة إلا عبر إجراء نهائي معتمد، ولا يمكن لأي مستخدم حذفها.',
  ),
  'fixity' => 
  array (
    'ref' => 'PREMIS 3.0 · ISO 14721 (OAIS)',
    'en' => 'The SHA-256 fingerprint is computed at capture. Recomputing it later proves that the file has not changed by a single bit.',
    'fr' => 'L\'empreinte SHA-256 est calculée à la capture. La recalculer plus tard prouve que le fichier n\'a pas changé d\'un seul bit.',
    'ar' => 'تُحسب بصمة SHA-256 عند الالتقاط. وإعادة حسابها لاحقًا تثبت أن الملف لم يتغير ولو بِتٍّ واحد.',
  ),
  'formats' => 
  array (
    'ref' => 'ISO 19005 (PDF/A) · ISO 13008',
    'en' => 'Some formats are better suited to long-term preservation. Other formats are accepted but flagged, so that a conversion can be planned.',
    'fr' => 'Certains formats conviennent mieux à la conservation à long terme. Les autres sont acceptés mais signalés, pour planifier une conversion.',
    'ar' => 'بعض الصيغ أنسب من غيرها للحفظ طويل الأمد. تُقبل الصيغ الأخرى لكن يُنبَّه إليها حتى يُخطَّط لتحويلها.',
  ),
  'audit' => 
  array (
    'ref' => 'NF Z42-013:2020 · ISO 14641:2018 · ISO/IEC 27001 A.8.15',
    'en' => 'Every event is written once and chained to the previous one by a SHA-256 hash. Changing or deleting any past event breaks the chain, and the verification shows where.',
    'fr' => 'Chaque événement est écrit une seule fois et chaîné au précédent par une empreinte SHA-256. Modifier ou supprimer un événement passé casse la chaîne, et la vérification montre où.',
    'ar' => 'يُكتب كل حدث مرة واحدة ويُربط بالحدث السابق ببصمة SHA-256. وأي تعديل لحدث سابق أو حذف له يكسر السلسلة، ويُظهر الفحص موضع الكسر.',
  ),
  'doctypes' => 
  array (
    'ref' => 'ISO 23081-1:2017 · MoReq2010 Metadata model service',
    'en' => 'Document types (contract, invoice, minutes...) carry their own metadata model, so that each kind of record is described consistently.',
    'fr' => 'Les types documentaires (contrat, facture, procès-verbal…) portent leur propre modèle de métadonnées, pour que chaque catégorie de record soit décrite de façon homogène.',
    'ar' => 'لكل نوع من المستندات (عقد، فاتورة، محضر…) نموذج بيانات وصفية خاص، حتى يُوصف كل صنف من الوثائق بطريقة موحدة.',
  ),
  'retention' => 
  array (
    'ref' => 'ISO 15489-1:2016 §8.3, §9.9 · MoReq2010 §9 Disposal schedules · Oman Law 60/2007 · NRAA common schedule (2012)',
    'en' => 'Each heading carries a retention rule: an active period, a semi-active period, then a final disposition (permanent ح.د, review إن, destruction إت). The clock starts at the closure of the folder or at a recorded event; dates are recalculated whenever the rule changes.',
    'fr' => 'Chaque rubrique porte une règle de conservation : une durée courante, une durée intermédiaire, puis un sort final (conservation définitive ح.د, tri إن, destruction إت). Le délai part de la clôture du dossier ou d\'un événement enregistré ; les dates sont recalculées dès que la règle change.',
    'ar' => 'لكل بند قاعدة استبقاء: مدة جارية، ثم مدة وسيطة، ثم إجراء نهائي (حفظ دائم ح.د، انتقاء إن، إتلاف إت). يبدأ الحساب من إغلاق الملف أو من حدث مسجَّل، وتُعاد حساب التواريخ كلما تغيرت القاعدة.',
  ),
  'holds' => 
  array (
    'ref' => 'ISO 15489-1:2016 §9.9 · MoReq2010 §9.1.4 Holds · ISO 16175-1',
    'en' => 'A legal hold suspends the disposition of the folders it covers (litigation, audit, inquiry). It overrides the retention schedule until it is released, and both actions are traced.',
    'fr' => 'Un gel (legal hold) suspend le sort final des dossiers qu\'il couvre (litige, audit, enquête). Il prime sur le calendrier de conservation jusqu\'à sa levée ; les deux actions sont tracées.',
    'ar' => 'يوقف التجميد القانوني الإجراء النهائي للملفات المشمولة به (نزاع، تدقيق، تحقيق). وهو مقدَّم على جدول مدد الاستبقاء حتى يُرفع، ويُسجَّل الوضع والرفع كلاهما.',
  ),
  'disposition' => 
  array (
    'ref' => 'ISO 15489-1:2016 §9.9 · MoReq2010 §9.3 Disposal · Oman Law 60/2007 (approval of the NRAA)',
    'en' => 'Destruction is never automatic: a list is prepared, approved by another person with the reference of the archives authority, then executed. The files are removed; the metadata and a certificate with its SHA-256 fingerprint remain as evidence.',
    'fr' => 'La destruction n\'est jamais automatique : une liste est préparée, approuvée par une autre personne avec la référence de l\'autorité des archives, puis exécutée. Les fichiers sont supprimés ; les métadonnées et un procès-verbal avec son empreinte SHA-256 restent comme preuve.',
    'ar' => 'لا يكون الإتلاف تلقائيًا أبدًا: تُعَدّ قائمة، ثم يوافق عليها شخص آخر مع مرجع موافقة هيئة الوثائق، ثم تُنفَّذ. تُحذف الملفات الرقمية، وتبقى البيانات الوصفية ومحضر مختوم ببصمة SHA-256 دليلًا.',
  ),
  'transfer' => 
  array (
    'ref' => 'ISO 14721:2012 (OAIS) · ISO 15489-1 §9.9 · Oman Law 60/2007 (transfer to the NRAA)',
    'en' => 'Records of permanent value are transferred as a submission package: the files, their metadata and a manifest of SHA-256 fingerprints, so that the archives can check that nothing was altered on the way.',
    'fr' => 'Les records à valeur permanente sont versés sous forme de paquet (SIP) : les fichiers, leurs métadonnées et un manifeste d\'empreintes SHA-256, pour que le service d\'archives vérifie que rien n\'a été altéré.',
    'ar' => 'تُرحَّل الوثائق ذات القيمة الدائمة في حزمة إيداع: الملفات وبياناتها الوصفية وقائمة ببصمات SHA-256، حتى يتحقق الأرشيف من أن شيئًا لم يتغير أثناء النقل.',
  ),
  'mail' => 
  array (
    'ref' => 'ISO 15489-1:2016 §9.3 (registration) · Oman executive regulation of law 60/2007, art. 8-9 · NRAA procedures guide (2010) §3.1',
    'en' => 'Every letter received or sent is registered once: a unique number, the date, the correspondent and the subject. It is routed to the unit in charge, its reply is followed against a due date, and it is filed in the folder of its matter, where it becomes a document like any other.',
    'fr' => 'Chaque lettre reçue ou envoyée est enregistrée une seule fois : un numéro unique, la date, le correspondant et l\'objet. Elle est transmise à l\'unité compétente, sa réponse est suivie par rapport à une échéance, et elle est classée dans le dossier de son affaire, où elle devient un document comme les autres.',
    'ar' => 'تُقيَّد كل رسالة واردة أو صادرة مرة واحدة: رقم فريد والتاريخ والجهة المراسِلة والموضوع. وتُحال إلى الوحدة المختصة، ويُتابَع الرد عليها في أجل محدد، ثم تُحفظ في ملف موضوعها حيث تصبح مستندًا كغيره.',
  ),
  'workflow' => 
  array (
    'ref' => 'ISO 15489-1:2016 §8.4 (business processes) · ISO 16175-1:2020 · MoReq2010',
    'en' => 'An approval circuit makes the business process visible: each step names who reviews, approves or signs, every decision is traced, and the document cannot change while it is in the circuit, so that what was approved is exactly what is kept.',
    'fr' => 'Un circuit de validation rend visible le processus métier : chaque étape désigne qui vérifie, approuve ou signe, chaque décision est tracée, et le document ne peut pas changer pendant le circuit, de sorte que ce qui a été approuvé est exactement ce qui est conservé.',
    'ar' => 'يُظهر مسار العمل الإجراءَ الإداري بوضوح: تحدد كل مرحلة من يراجع أو يوافق أو يوقّع، وكل قرار يُسجَّل، ولا يمكن تغيير المستند أثناء المسار، حتى يكون ما تمت الموافقة عليه هو بالضبط ما يُحفظ.',
  ),
  'nominal' => 
  array (
    'ref' => 'ISO 15489-1:2016 §8.4 · NRAA classification scheme (5 levels) · MoReq2010 §3',
    'en' => 'The lowest level of the classification scheme is a nominative list: the names of the records an activity produces. Naming a document from this list links it to its code and to its retention rule, and keeps titles consistent across the organisation.',
    'fr' => 'Le niveau le plus bas du plan de classification est une liste nominative : les noms des documents que produit une activité. Nommer un document à partir de cette liste le relie à son code et à sa règle de conservation, et garde des intitulés homogènes dans tout l\'organisme.',
    'ar' => 'المستوى الأدنى من خطة التصنيف قائمة اسمية: أسماء الوثائق التي ينتجها النشاط. وتسمية المستند من هذه القائمة تربطه برمزه وبقاعدة استبقائه، وتوحّد التسميات في الجهة كلها.',
  ),
  'semi_active' => 
  array (
    'ref' => 'ISO 15489-1:2016 §9.6–9.7 · NRAA procedures guide (2010) · Oman Law 60/2007',
    'en' => 'When the active period ends, the folder leaves the office for the intermediate (semi-active) storage, with a transfer slip. It stays there, rarely consulted, until its disposition date.',
    'fr' => 'À la fin de la durée courante, le dossier quitte le bureau pour l\'archivage intermédiaire (semi-actif), avec un bordereau de transfert. Il y reste, rarement consulté, jusqu\'à la date de son sort final.',
    'ar' => 'عند انتهاء المدة الجارية يُحوَّل الملف من المكتب إلى الأرشيف الوسيط (المرحلة شبه النشطة) بكشف تحويل، ويبقى فيه قليل الاستعمال حتى موعد إجرائه النهائي.',
  ),
  'assistant' => 
  array (
    'ref' => 'ISO 23081-1:2017 · ISO 15489-1:2016 §5.2',
    'en' => 'The machine suggests, a person decides. The suggestion, the version of the engine, the text it read, the decision, its reason and its author are kept together: years later, anyone can explain why a document received its code. The engine cannot declare, transfer or destroy anything.',
    'fr' => 'La machine suggère, une personne décide. La suggestion, la version du moteur, le texte lu, la décision, son motif et son auteur sont conservés ensemble : des années plus tard, chacun peut expliquer pourquoi un document a reçu sa cote. Le moteur ne peut rien déclarer, transférer ni détruire.',
    'ar' => 'الآلة تقترح والإنسان يقرر. ويُحفظ معًا الاقتراح وإصدار المحرك والنص المقروء والقرار وسببه وصاحبه، حتى يمكن بعد سنوات تفسير سبب إسناد الرمز إلى المستند. ولا يستطيع المحرك التصريح بأي وثيقة أو تحويلها أو إتلافها.',
  ),
);
