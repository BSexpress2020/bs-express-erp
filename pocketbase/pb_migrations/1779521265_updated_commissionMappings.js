/// <reference path="../pb_data/types.d.ts" />
migrate((app) => {
  const collection = app.findCollectionByNameOrId("pbc_1491913224")

  // add field
  collection.fields.addAt(8, new Field({
    "autogeneratePattern": "",
    "help": "",
    "hidden": false,
    "id": "text4265918775",
    "max": 0,
    "min": 0,
    "name": "branchCode",
    "pattern": "",
    "presentable": false,
    "primaryKey": false,
    "required": false,
    "system": false,
    "type": "text"
  }))

  // add field
  collection.fields.addAt(9, new Field({
    "help": "",
    "hidden": false,
    "id": "json2436751500",
    "maxSize": 2000000,
    "name": "senderNames",
    "presentable": false,
    "required": false,
    "system": false,
    "type": "json"
  }))

  // add field
  collection.fields.addAt(10, new Field({
    "autogeneratePattern": "",
    "help": "",
    "hidden": false,
    "id": "text3524221965",
    "max": 0,
    "min": 0,
    "name": "senderNameText",
    "pattern": "",
    "presentable": false,
    "primaryKey": false,
    "required": false,
    "system": false,
    "type": "text"
  }))

  // add field
  collection.fields.addAt(11, new Field({
    "autogeneratePattern": "",
    "help": "",
    "hidden": false,
    "id": "text1457941275",
    "max": 0,
    "min": 0,
    "name": "senderName",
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
    "id": "text4082587985",
    "max": 0,
    "min": 0,
    "name": "areaType",
    "pattern": "",
    "presentable": false,
    "primaryKey": false,
    "required": false,
    "system": false,
    "type": "text"
  }))

  // add field
  collection.fields.addAt(13, new Field({
    "help": "",
    "hidden": false,
    "id": "number195599183",
    "max": null,
    "min": null,
    "name": "commissionRate9",
    "onlyInt": false,
    "presentable": false,
    "required": false,
    "system": false,
    "type": "number"
  }))

  // add field
  collection.fields.addAt(14, new Field({
    "help": "",
    "hidden": false,
    "id": "number2616246086",
    "max": null,
    "min": null,
    "name": "commissionRate68",
    "onlyInt": false,
    "presentable": false,
    "required": false,
    "system": false,
    "type": "number"
  }))

  // add field
  collection.fields.addAt(15, new Field({
    "autogeneratePattern": "",
    "help": "",
    "hidden": false,
    "id": "text2780151725",
    "max": 0,
    "min": 0,
    "name": "customerGroup",
    "pattern": "",
    "presentable": false,
    "primaryKey": false,
    "required": false,
    "system": false,
    "type": "text"
  }))

  // add field
  collection.fields.addAt(16, new Field({
    "autogeneratePattern": "",
    "help": "",
    "hidden": false,
    "id": "text20966642",
    "max": 0,
    "min": 0,
    "name": "accountingTeam",
    "pattern": "",
    "presentable": false,
    "primaryKey": false,
    "required": false,
    "system": false,
    "type": "text"
  }))

  // add field
  collection.fields.addAt(17, new Field({
    "autogeneratePattern": "",
    "help": "",
    "hidden": false,
    "id": "text1301385976",
    "max": 0,
    "min": 0,
    "name": "supervisor",
    "pattern": "",
    "presentable": false,
    "primaryKey": false,
    "required": false,
    "system": false,
    "type": "text"
  }))

  // add field
  collection.fields.addAt(18, new Field({
    "autogeneratePattern": "",
    "help": "",
    "hidden": false,
    "id": "text467822998",
    "max": 0,
    "min": 0,
    "name": "deliveryLine",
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
    "id": "text3303056927",
    "max": 0,
    "min": 0,
    "name": "team",
    "pattern": "",
    "presentable": false,
    "primaryKey": false,
    "required": false,
    "system": false,
    "type": "text"
  }))

  // add field
  collection.fields.addAt(20, new Field({
    "help": "",
    "hidden": false,
    "id": "bool2323052248",
    "name": "isActive",
    "presentable": false,
    "required": false,
    "system": false,
    "type": "bool"
  }))

  // add field
  collection.fields.addAt(21, new Field({
    "autogeneratePattern": "",
    "help": "",
    "hidden": false,
    "id": "text1661556717",
    "max": 0,
    "min": 0,
    "name": "bsBookingReferral",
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
  collection.fields.addAt(23, new Field({
    "autogeneratePattern": "",
    "help": "",
    "hidden": false,
    "id": "text3616816488",
    "max": 0,
    "min": 0,
    "name": "area",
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
    "id": "text2760334091",
    "max": 0,
    "min": 0,
    "name": "bookingReferral",
    "pattern": "",
    "presentable": false,
    "primaryKey": false,
    "required": false,
    "system": false,
    "type": "text"
  }))

  // add field
  collection.fields.addAt(25, new Field({
    "help": "",
    "hidden": false,
    "id": "bool4206062621",
    "name": "isArchived",
    "presentable": false,
    "required": false,
    "system": false,
    "type": "bool"
  }))

  // add field
  collection.fields.addAt(26, new Field({
    "help": "",
    "hidden": false,
    "id": "date1099083232",
    "max": "",
    "min": "",
    "name": "archivedAt",
    "presentable": false,
    "required": false,
    "system": false,
    "type": "date"
  }))

  // add field
  collection.fields.addAt(27, new Field({
    "autogeneratePattern": "",
    "help": "",
    "hidden": false,
    "id": "text337543838",
    "max": 0,
    "min": 0,
    "name": "archivedBy",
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
  collection.fields.addAt(29, new Field({
    "help": "",
    "hidden": false,
    "id": "number2996242790",
    "max": null,
    "min": null,
    "name": "usageCount",
    "onlyInt": false,
    "presentable": false,
    "required": false,
    "system": false,
    "type": "number"
  }))

  // add field
  collection.fields.addAt(30, new Field({
    "help": "",
    "hidden": false,
    "id": "date1185732563",
    "max": "",
    "min": "",
    "name": "lastUsedAt",
    "presentable": false,
    "required": false,
    "system": false,
    "type": "date"
  }))

  // add field
  collection.fields.addAt(31, new Field({
    "help": "",
    "hidden": false,
    "id": "date3175243278",
    "max": "",
    "min": "",
    "name": "updatedAt",
    "presentable": false,
    "required": false,
    "system": false,
    "type": "date"
  }))

  // add field
  collection.fields.addAt(32, new Field({
    "help": "",
    "hidden": false,
    "id": "date2261412156",
    "max": "",
    "min": "",
    "name": "createdAt",
    "presentable": false,
    "required": false,
    "system": false,
    "type": "date"
  }))

  return app.save(collection)
}, (app) => {
  const collection = app.findCollectionByNameOrId("pbc_1491913224")

  // remove field
  collection.fields.removeById("text4265918775")

  // remove field
  collection.fields.removeById("json2436751500")

  // remove field
  collection.fields.removeById("text3524221965")

  // remove field
  collection.fields.removeById("text1457941275")

  // remove field
  collection.fields.removeById("text4082587985")

  // remove field
  collection.fields.removeById("number195599183")

  // remove field
  collection.fields.removeById("number2616246086")

  // remove field
  collection.fields.removeById("text2780151725")

  // remove field
  collection.fields.removeById("text20966642")

  // remove field
  collection.fields.removeById("text1301385976")

  // remove field
  collection.fields.removeById("text467822998")

  // remove field
  collection.fields.removeById("text3303056927")

  // remove field
  collection.fields.removeById("bool2323052248")

  // remove field
  collection.fields.removeById("text1661556717")

  // remove field
  collection.fields.removeById("text1273576762")

  // remove field
  collection.fields.removeById("text3616816488")

  // remove field
  collection.fields.removeById("text2760334091")

  // remove field
  collection.fields.removeById("bool4206062621")

  // remove field
  collection.fields.removeById("date1099083232")

  // remove field
  collection.fields.removeById("text337543838")

  // remove field
  collection.fields.removeById("text3719690457")

  // remove field
  collection.fields.removeById("number2996242790")

  // remove field
  collection.fields.removeById("date1185732563")

  // remove field
  collection.fields.removeById("date3175243278")

  // remove field
  collection.fields.removeById("date2261412156")

  return app.save(collection)
})
