export const storeCategories = [
  {key:"phone",name:"Điện thoại",description:"iPhone, Samsung và điện thoại Android",image:"/images/journal/journal-phone.jpg"},
  {key:"laptop",name:"Laptop",description:"MacBook, laptop học tập và làm việc",image:"/images/editorial/laptop.jpg"},
  {key:"tablet",name:"Máy tính bảng",description:"iPad và máy tính bảng Android",image:"/images/editorial/tablet.jpg"},
  {key:"camera",name:"Máy ảnh",description:"Máy ảnh và thiết bị nhiếp ảnh",image:"/images/editorial/camera.jpg"},
  {key:"watch",name:"Đồng hồ",description:"Đồng hồ thông minh và thiết bị đeo",image:"/images/editorial/watch.jpg"},
];
export const shopUrl=(values:Record<string,string>)=>{const p=new URLSearchParams();Object.entries(values).forEach(([k,v])=>{if(v&&v!=="all")p.set(k,v);});return `/shop${p.size?`?${p}`:""}`;};
export const priceBands:Record<string,{name:string;min:number;max:number}>={all:{name:"Tất cả mức giá",min:0,max:Infinity},under5:{name:"Dưới 5 triệu",min:0,max:5000000},from5:{name:"Từ 5 đến dưới 10 triệu",min:5000000,max:10000000},from10:{name:"Từ 10 đến dưới 20 triệu",min:10000000,max:20000000},above20:{name:"Từ 20 triệu trở lên",min:20000000,max:Infinity}};
export const searchable=(text:string)=>text.normalize("NFD").replace(/[\u0300-\u036f]/g,"").replace(/đ/gi,"d").toLowerCase();
