/// <reference path="../pb_data/types.d.ts" />
migrate((app) => {
  const collection = app.findCollectionByNameOrId("pbc_4030889036")

  // update collection data
  unmarshal({
    "updateRule": "@request.auth.id != \"\""
  }, collection)

  // add field
  collection.fields.addAt(11, new Field({
    "autogeneratePattern": "",
    "help": "",
    "hidden": false,
    "id": "text1194979612",
    "max": 0,
    "min": 0,
    "name": "carrier",
    "pattern": "",
    "presentable": false,
    "primaryKey": false,
    "required": false,
    "system": false,
    "type": "text"
  }))

  // add field
  collection.fields.addAt(12, new Field({
    "autogeneratePattern": "",
    "help": "",
    "hidden": false,
    "id": "text581974904",
    "max": 0,
    "min": 0,
    "name": "orderNo",
    "pattern": "",
    "presentable": false,
    "primaryKey": false,
    "required": false,
    "system": false,
    "type": "text"
  }))

  // add field
  collection.fields.addAt(13, new Field({
    "autogeneratePattern": "",
    "help": "",
    "hidden": false,
    "id": "text1138201242",
    "max": 0,
    "min": 0,
    "name": "serviceType",
    "pattern": "",
    "presentable": false,
    "primaryKey": false,
    "required": false,
    "system": false,
    "type": "text"
  }))

  // add field
  collection.fields.addAt(14, new Field({
    "help": "",
    "hidden": false,
    "id": "date77385438",
    "max": "",
    "min": "",
    "name": "orderDate",
    "presentable": false,
    "required": false,
    "system": false,
    "type": "date"
  }))

  // add field
  collection.fields.addAt(15, new Field({
    "help": "",
    "hidden": false,
    "id": "date3585989387",
    "max": "",
    "min": "",
    "name": "cutoffDate",
    "presentable": false,
    "required": false,
    "system": false,
    "type": "date"
  }))

  // add field
  collection.fields.addAt(16, new Field({
    "help": "",
    "hidden": false,
    "id": "date2044009385",
    "max": "",
    "min": "",
    "name": "deliveredDate",
    "presentable": false,
    "required": false,
    "system": false,
    "type": "date"
  }))

  // add field
  collection.fields.addAt(17, new Field({
    "help": "",
    "hidden": false,
    "id": "date1576832186",
    "max": "",
    "min": "",
    "name": "createdDate",
    "presentable": false,
    "required": false,
    "system": false,
    "type": "date"
  }))

  // add field
  collection.fields.addAt(18, new Field({
    "autogeneratePattern": "",
    "help": "",
    "hidden": false,
    "id": "text723561293",
    "max": 0,
    "min": 0,
    "name": "branchGroup",
    "pattern": "",
    "presentable": false,
    "primaryKey": false,
    "required": false,
    "system": false,
    "type": "text"
  }))

  // add field
  collection.fields.addAt(19, new Field({
    "autogeneratePattern": "",
    "help": "",
    "hidden": false,
    "id": "text3719690457",
    "max": 0,
    "min": 0,
    "name": "reportBranchGroup",
    "pattern": "",
    "presentable": false,
    "primaryKey": false,
    "required": false,
    "system": false,
    "type": "text"
  }))

  // add field
  collection.fields.addAt(20, new Field({
    "autogeneratePattern": "",
    "help": "",
    "hidden": false,
    "id": "text93300358",
    "max": 0,
    "min": 0,
    "name": "branchType",
    "pattern": "",
    "presentable": false,
    "primaryKey": false,
    "required": false,
    "system": false,
    "type": "text"
  }))

  // add field
  collection.fields.addAt(21, new Field({
    "autogeneratePattern": "",
    "help": "",
    "hidden": false,
    "id": "text2462896823",
    "max": 0,
    "min": 0,
    "name": "lineType",
    "pattern": "",
    "presentable": false,
    "primaryKey": false,
    "required": false,
    "system": false,
    "type": "text"
  }))

  // add field
  collection.fields.addAt(22, new Field({
    "autogeneratePattern": "",
    "help": "",
    "hidden": false,
    "id": "text258142582",
    "max": 0,
    "min": 0,
    "name": "region",
    "pattern": "",
    "presentable": false,
    "primaryKey": false,
    "required": false,
    "system": false,
    "type": "text"
  }))

  // add field
  collection.fields.addAt(23, new Field({
    "autogeneratePattern": "",
    "help": "",
    "hidden": false,
    "id": "text2041417573",
    "max": 0,
    "min": 0,
    "name": "currentLocation",
    "pattern": "",
    "presentable": false,
    "primaryKey": false,
    "required": false,
    "system": false,
    "type": "text"
  }))

  // add field
  collection.fields.addAt(24, new Field({
    "autogeneratePattern": "",
    "help": "",
    "hidden": false,
    "id": "text601118032",
    "max": 0,
    "min": 0,
    "name": "currentLoc",
    "pattern": "",
    "presentable": false,
    "primaryKey": false,
    "required": false,
    "system": false,
    "type": "text"
  }))

  // add field
  collection.fields.addAt(25, new Field({
    "autogeneratePattern": "",
    "help": "",
    "hidden": false,
    "id": "text2363381545",
    "max": 0,
    "min": 0,
    "name": "type",
    "pattern": "",
    "presentable": false,
    "primaryKey": false,
    "required": false,
    "system": false,
    "type": "text"
  }))

  // add field
  collection.fields.addAt(26, new Field({
    "autogeneratePattern": "",
    "help": "",
    "hidden": false,
    "id": "text658587153",
    "max": 0,
    "min": 0,
    "name": "senderPhone",
    "pattern": "",
    "presentable": false,
    "primaryKey": false,
    "required": false,
    "system": false,
    "type": "text"
  }))

  // add field
  collection.fields.addAt(27, new Field({
    "autogeneratePattern": "",
    "help": "",
    "hidden": false,
    "id": "text3722609916",
    "max": 0,
    "min": 0,
    "name": "receiverPhone",
    "pattern": "",
    "presentable": false,
    "primaryKey": false,
    "required": false,
    "system": false,
    "type": "text"
  }))

  // add field
  collection.fields.addAt(28, new Field({
    "autogeneratePattern": "",
    "help": "",
    "hidden": false,
    "id": "text91202065",
    "max": 0,
    "min": 0,
    "name": "receiverAddress",
    "pattern": "",
    "presentable": false,
    "primaryKey": false,
    "required": false,
    "system": false,
    "type": "text"
  }))

  // add field
  collection.fields.addAt(29, new Field({
    "autogeneratePattern": "",
    "help": "",
    "hidden": false,
    "id": "text1803644996",
    "max": 0,
    "min": 0,
    "name": "sales",
    "pattern": "",
    "presentable": false,
    "primaryKey": false,
    "required": false,
    "system": false,
    "type": "text"
  }))

  // add field
  collection.fields.addAt(30, new Field({
    "autogeneratePattern": "",
    "help": "",
    "hidden": false,
    "id": "text1361120744",
    "max": 0,
    "min": 0,
    "name": "paymentCondition",
    "pattern": "",
    "presentable": false,
    "primaryKey": false,
    "required": false,
    "system": false,
    "type": "text"
  }))

  // add field
  collection.fields.addAt(31, new Field({
    "autogeneratePattern": "",
    "help": "",
    "hidden": false,
    "id": "text2223302008",
    "max": 0,
    "min": 0,
    "name": "paymentMethod",
    "pattern": "",
    "presentable": false,
    "primaryKey": false,
    "required": false,
    "system": false,
    "type": "text"
  }))

  // add field
  collection.fields.addAt(32, new Field({
    "autogeneratePattern": "",
    "help": "",
    "hidden": false,
    "id": "text3545646658",
    "max": 0,
    "min": 0,
    "name": "createdBy",
    "pattern": "",
    "presentable": false,
    "primaryKey": false,
    "required": false,
    "system": false,
    "type": "text"
  }))

  // add field
  collection.fields.addAt(33, new Field({
    "help": "",
    "hidden": false,
    "id": "number130897217",
    "max": null,
    "min": null,
    "name": "weight",
    "onlyInt": false,
    "presentable": false,
    "required": false,
    "system": false,
    "type": "number"
  }))

  // add field
  collection.fields.addAt(34, new Field({
    "help": "",
    "hidden": false,
    "id": "number2683508278",
    "max": null,
    "min": null,
    "name": "quantity",
    "onlyInt": false,
    "presentable": false,
    "required": false,
    "system": false,
    "type": "number"
  }))

  // add field
  collection.fields.addAt(35, new Field({
    "help": "",
    "hidden": false,
    "id": "number3605678712",
    "max": null,
    "min": null,
    "name": "codReceived",
    "onlyInt": false,
    "presentable": false,
    "required": false,
    "system": false,
    "type": "number"
  }))

  // add field
  collection.fields.addAt(36, new Field({
    "help": "",
    "hidden": false,
    "id": "number322602070",
    "max": null,
    "min": null,
    "name": "orderTotal",
    "onlyInt": false,
    "presentable": false,
    "required": false,
    "system": false,
    "type": "number"
  }))

  // add field
  collection.fields.addAt(37, new Field({
    "help": "",
    "hidden": false,
    "id": "number2888163572",
    "max": null,
    "min": null,
    "name": "controlTotal",
    "onlyInt": false,
    "presentable": false,
    "required": false,
    "system": false,
    "type": "number"
  }))

  // add field
  collection.fields.addAt(38, new Field({
    "help": "",
    "hidden": false,
    "id": "number4251596656",
    "max": null,
    "min": null,
    "name": "destinationTotal",
    "onlyInt": false,
    "presentable": false,
    "required": false,
    "system": false,
    "type": "number"
  }))

  // add field
  collection.fields.addAt(39, new Field({
    "help": "",
    "hidden": false,
    "id": "number673137023",
    "max": null,
    "min": null,
    "name": "discountAmount",
    "onlyInt": false,
    "presentable": false,
    "required": false,
    "system": false,
    "type": "number"
  }))

  // add field
  collection.fields.addAt(40, new Field({
    "help": "",
    "hidden": false,
    "id": "number2083397328",
    "max": null,
    "min": null,
    "name": "commissionRate",
    "onlyInt": false,
    "presentable": false,
    "required": false,
    "system": false,
    "type": "number"
  }))

  // add field
  collection.fields.addAt(41, new Field({
    "help": "",
    "hidden": false,
    "id": "number2362149021",
    "max": null,
    "min": null,
    "name": "commissionNet",
    "onlyInt": false,
    "presentable": false,
    "required": false,
    "system": false,
    "type": "number"
  }))

  // add field
  collection.fields.addAt(42, new Field({
    "autogeneratePattern": "",
    "help": "",
    "hidden": false,
    "id": "text749372832",
    "max": 0,
    "min": 0,
    "name": "commissionMappingStatus",
    "pattern": "",
    "presentable": false,
    "primaryKey": false,
    "required": false,
    "system": false,
    "type": "text"
  }))

  // add field
  collection.fields.addAt(43, new Field({
    "autogeneratePattern": "",
    "help": "",
    "hidden": false,
    "id": "text4081243847",
    "max": 0,
    "min": 0,
    "name": "commissionMappingId",
    "pattern": "",
    "presentable": false,
    "primaryKey": false,
    "required": false,
    "system": false,
    "type": "text"
  }))

  // add field
  collection.fields.addAt(44, new Field({
    "autogeneratePattern": "",
    "help": "",
    "hidden": false,
    "id": "text1273576762",
    "max": 0,
    "min": 0,
    "name": "mappingStatus",
    "pattern": "",
    "presentable": false,
    "primaryKey": false,
    "required": false,
    "system": false,
    "type": "text"
  }))

  // add field
  collection.fields.addAt(45, new Field({
    "autogeneratePattern": "",
    "help": "",
    "hidden": false,
    "id": "text3403581",
    "max": 0,
    "min": 0,
    "name": "importBatchId",
    "pattern": "",
    "presentable": false,
    "primaryKey": false,
    "required": false,
    "system": false,
    "type": "text"
  }))

  // add field
  collection.fields.addAt(46, new Field({
    "help": "",
    "hidden": false,
    "id": "bool3660828046",
    "name": "commissionMatched",
    "presentable": false,
    "required": false,
    "system": false,
    "type": "bool"
  }))

  // add field
  collection.fields.addAt(47, new Field({
    "help": "",
    "hidden": false,
    "id": "bool160517291",
    "name": "isNineProvince",
    "presentable": false,
    "required": false,
    "system": false,
    "type": "bool"
  }))

  // add field
  collection.fields.addAt(48, new Field({
    "help": "",
    "hidden": false,
    "id": "bool2019488135",
    "name": "isMainRevenue",
    "presentable": false,
    "required": false,
    "system": false,
    "type": "bool"
  }))

  // add field
  collection.fields.addAt(49, new Field({
    "help": "",
    "hidden": false,
    "id": "bool105108604",
    "name": "isNetwork",
    "presentable": false,
    "required": false,
    "system": false,
    "type": "bool"
  }))

  // add field
  collection.fields.addAt(50, new Field({
    "help": "",
    "hidden": false,
    "id": "bool4143053276",
    "name": "isDropPoint",
    "presentable": false,
    "required": false,
    "system": false,
    "type": "bool"
  }))

  // add field
  collection.fields.addAt(51, new Field({
    "help": "",
    "hidden": false,
    "id": "bool1955622462",
    "name": "isCallin",
    "presentable": false,
    "required": false,
    "system": false,
    "type": "bool"
  }))

  // add field
  collection.fields.addAt(52, new Field({
    "help": "",
    "hidden": false,
    "id": "bool1226244690",
    "name": "isSaleDriver",
    "presentable": false,
    "required": false,
    "system": false,
    "type": "bool"
  }))

  // add field
  collection.fields.addAt(53, new Field({
    "help": "",
    "hidden": false,
    "id": "bool1599779888",
    "name": "isOnline",
    "presentable": false,
    "required": false,
    "system": false,
    "type": "bool"
  }))

  // add field
  collection.fields.addAt(54, new Field({
    "help": "",
    "hidden": false,
    "id": "bool1576765303",
    "name": "isRcPickup",
    "presentable": false,
    "required": false,
    "system": false,
    "type": "bool"
  }))

  // add field
  collection.fields.addAt(55, new Field({
    "help": "",
    "hidden": false,
    "id": "bool4268509674",
    "name": "isFullTruckLoad",
    "presentable": false,
    "required": false,
    "system": false,
    "type": "bool"
  }))

  // add field
  collection.fields.addAt(56, new Field({
    "help": "",
    "hidden": false,
    "id": "bool397558546",
    "name": "isEcommerce",
    "presentable": false,
    "required": false,
    "system": false,
    "type": "bool"
  }))

  // add field
  collection.fields.addAt(57, new Field({
    "help": "",
    "hidden": false,
    "id": "bool166875284",
    "name": "is360Truck",
    "presentable": false,
    "required": false,
    "system": false,
    "type": "bool"
  }))

  // add field
  collection.fields.addAt(58, new Field({
    "help": "",
    "hidden": false,
    "id": "json1111784733",
    "maxSize": 2000000,
    "name": "rawData",
    "presentable": false,
    "required": false,
    "system": false,
    "type": "json"
  }))

  return app.save(collection)
}, (app) => {
  const collection = app.findCollectionByNameOrId("pbc_4030889036")

  // update collection data
  unmarshal({
    "updateRule": null
  }, collection)

  // remove field
  collection.fields.removeById("text1194979612")

  // remove field
  collection.fields.removeById("text581974904")

  // remove field
  collection.fields.removeById("text1138201242")

  // remove field
  collection.fields.removeById("date77385438")

  // remove field
  collection.fields.removeById("date3585989387")

  // remove field
  collection.fields.removeById("date2044009385")

  // remove field
  collection.fields.removeById("date1576832186")

  // remove field
  collection.fields.removeById("text723561293")

  // remove field
  collection.fields.removeById("text3719690457")

  // remove field
  collection.fields.removeById("text93300358")

  // remove field
  collection.fields.removeById("text2462896823")

  // remove field
  collection.fields.removeById("text258142582")

  // remove field
  collection.fields.removeById("text2041417573")

  // remove field
  collection.fields.removeById("text601118032")

  // remove field
  collection.fields.removeById("text2363381545")

  // remove field
  collection.fields.removeById("text658587153")

  // remove field
  collection.fields.removeById("text3722609916")

  // remove field
  collection.fields.removeById("text91202065")

  // remove field
  collection.fields.removeById("text1803644996")

  // remove field
  collection.fields.removeById("text1361120744")

  // remove field
  collection.fields.removeById("text2223302008")

  // remove field
  collection.fields.removeById("text3545646658")

  // remove field
  collection.fields.removeById("number130897217")

  // remove field
  collection.fields.removeById("number2683508278")

  // remove field
  collection.fields.removeById("number3605678712")

  // remove field
  collection.fields.removeById("number322602070")

  // remove field
  collection.fields.removeById("number2888163572")

  // remove field
  collection.fields.removeById("number4251596656")

  // remove field
  collection.fields.removeById("number673137023")

  // remove field
  collection.fields.removeById("number2083397328")

  // remove field
  collection.fields.removeById("number2362149021")

  // remove field
  collection.fields.removeById("text749372832")

  // remove field
  collection.fields.removeById("text4081243847")

  // remove field
  collection.fields.removeById("text1273576762")

  // remove field
  collection.fields.removeById("text3403581")

  // remove field
  collection.fields.removeById("bool3660828046")

  // remove field
  collection.fields.removeById("bool160517291")

  // remove field
  collection.fields.removeById("bool2019488135")

  // remove field
  collection.fields.removeById("bool105108604")

  // remove field
  collection.fields.removeById("bool4143053276")

  // remove field
  collection.fields.removeById("bool1955622462")

  // remove field
  collection.fields.removeById("bool1226244690")

  // remove field
  collection.fields.removeById("bool1599779888")

  // remove field
  collection.fields.removeById("bool1576765303")

  // remove field
  collection.fields.removeById("bool4268509674")

  // remove field
  collection.fields.removeById("bool397558546")

  // remove field
  collection.fields.removeById("bool166875284")

  // remove field
  collection.fields.removeById("json1111784733")

  return app.save(collection)
})
