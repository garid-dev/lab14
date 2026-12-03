// submit.php: алдаатай буцаж ирвэл алдааны жагсаалт руу, амжилттай бол мэдэгдэл рүү focus шилжүүлнэ.
// JavaScript-гүй үед маягт бүрэн ажиллана — энэ нь зөвхөн гарын хэрэглэгчдэд туслах нэмэлт.
const summary = document.getElementById("error-summary");
if (summary) {
  summary.focus();
}
